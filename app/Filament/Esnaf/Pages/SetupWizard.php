<?php

namespace App\Filament\Esnaf\Pages;

use App\Enums\LocationMode;
use App\Enums\OfferType;
use App\Enums\PaymentMode;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Models\Tenant;
use App\Panel\TodayOverview;
use App\Panel\Visibility;
use App\Support\DecimalInput;
use App\Support\Terminology;
use App\Tenancy\TenantDefaults;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;

/**
 * The 5-minute setup (spec §2, §12): first service → working hours → "Sayfan yayında".
 * New owners land here until it is finished (RedirectToSetup). Every step saves at once, so a
 * closed tab resumes from what was saved: the wizard's service is the tenant's first offer.
 */
class SetupWizard extends Page
{
    protected static ?string $slug = 'kurulum';

    protected static bool $shouldRegisterNavigation = false;

    public int $step = 1;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Visibility::isOwner();
    }

    public function getTitle(): string
    {
        return __('panel.setup.title');
    }

    public function mount(): void
    {
        $offer = $this->offer();
        $hours = $this->staff()?->workingHours()->orderBy('weekday')->get() ?? collect();

        $this->form->fill([
            'name' => $offer?->name,
            'duration_minutes' => $offer?->duration_minutes ?? 30,
            'price_minor' => $offer?->price_minor,
            'weekdays' => $hours->isEmpty() ? TenantDefaults::WEEKDAYS : $hours->pluck('weekday')->all(),
            'opens' => substr($hours->first()->starts_at ?? TenantDefaults::OPENS, 0, 5),
            'closes' => substr($hours->first()->ends_at ?? TenantDefaults::CLOSES, 0, 5),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $time = fn (string $name) => TextInput::make($name)->label(__("panel.setup.fields.{$name}"))
            ->type('time')->required()->regex('/^\d{2}:\d{2}$/');

        return $schema->statePath('data')->components([
            Section::make(__('panel.setup.steps.service'))->description(__('panel.setup.help.service'))
                ->visible(fn () => $this->step === 1)->columns(3)->schema([
                    TextInput::make('name')->label(__('offers.fields.name'))->required()->maxLength(120)
                        ->placeholder(fn () => Terminology::for($this->tenant()->profession)->get('sample_service')),
                    TextInput::make('duration_minutes')->label(__('offers.fields.duration'))->suffix(__('offers.minutes'))
                        ->required()->integer()->minValue(5)->maxValue(600),
                    // Typed as TL ("350" / "350,50"), stored as kuruş — same as the offer form.
                    TextInput::make('price_minor')->label(__('offers.fields.price'))->suffix('₺')->required()
                        ->regex(DecimalInput::PATTERN)->validationMessages(['regex' => __('offers.validation.price')])
                        ->formatStateUsing(fn ($state) => $state === null ? null : DecimalInput::money((int) $state))
                        ->dehydrateStateUsing(fn ($state) => DecimalInput::toHundredths((string) $state)),
                ]),
            Section::make(__('panel.setup.steps.hours'))->description(__('panel.setup.help.hours'))
                ->visible(fn () => $this->step === 2)->columns(2)->schema([
                    CheckboxList::make('weekdays')->label(__('panel.setup.fields.weekdays'))->required()->columns(4)->columnSpanFull()
                        ->options(__('staff.weekdays')),
                    $time('opens'),
                    $time('closes')->after('opens')->validationMessages(['after' => __('staff.validation.end_after_start')]),
                ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        // The schema is built before an action runs, so every step check is a closure.
        $on = fn (int ...$steps) => fn () => in_array($this->step, $steps, true);

        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->visible($on(1, 2))
                ->livewireSubmitHandler(fn () => $this->step === 1 ? 'saveService' : 'saveHours')
                ->footer([Actions::make([
                    Action::make('back')->label(__('panel.setup.back'))->color('gray')->visible($on(2))->action(fn () => $this->step = 1),
                    Action::make('nextService')->label(__('panel.setup.next'))->visible($on(1))->submit('saveService'),
                    Action::make('nextHours')->label(__('panel.setup.next'))->visible($on(2))->submit('saveHours'),
                ])]),
            Html::make(fn () => '<p class="mb-4">'.e(__('panel.setup.help.live')).'</p>'.view('filament.esnaf.page-link', $this->linkData())->render())
                ->visible($on(3)),
            Actions::make([Action::make('finish')->label(__('panel.setup.finish'))->action('finish')])->visible($on(3)),
        ]);
    }

    public function saveService(): void
    {
        $data = $this->form->getState();
        $offer = $this->offer() ?? new Offer([
            'type' => OfferType::Service, 'payment_mode' => PaymentMode::Unpaid,
            'location_mode' => LocationMode::InPerson, 'currency' => $this->tenant()->currency,
        ]);

        DB::transaction(function () use ($offer, $data) {
            $offer->fill(['name' => $data['name'], 'duration_minutes' => (int) $data['duration_minutes'], 'price_minor' => $data['price_minor']])->save();
            $offer->staffMembers()->sync(StaffMember::query()->where('is_active', true)->pluck('id'));
        });

        $this->step = 2;
    }

    public function saveHours(): void
    {
        $data = $this->form->getState();
        $staff = $this->staff();

        // Replaces the first staff member's default hours (TenantDefaults).
        DB::transaction(function () use ($staff, $data) {
            $staff->workingHours()->delete();
            foreach ($data['weekdays'] as $weekday) {
                $staff->workingHours()->create(['weekday' => (int) $weekday, 'starts_at' => $data['opens'], 'ends_at' => $data['closes']]);
            }
        });

        $this->step = 3;
    }

    public function finish(): void
    {
        if ($this->offer() === null) {
            $this->step = 1; // no bookable page without a service

            return;
        }

        $this->tenant()->forceFill(['setup_completed_at' => now()])->save();
        $this->redirect(Today::getUrl());
    }

    /** @return array<string, mixed> */
    private function linkData(): array
    {
        $link = route('public.bio', ['slug' => $this->tenant()->slug]);

        return ['tenant' => $this->tenant(), 'link' => $link, 'qr' => TodayOverview::qrSvg($link)];
    }

    private function offer(): ?Offer
    {
        return Offer::query()->oldest('id')->first();
    }

    private function staff(): ?StaffMember
    {
        return StaffMember::query()->oldest('id')->first();
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return Filament::getTenant();
    }
}
