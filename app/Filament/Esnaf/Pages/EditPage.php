<?php

namespace App\Filament\Esnaf\Pages;

use App\Filament\Pages\EditProfile;
use App\Models\Tenant;
use App\Models\TenantProfile;
use App\Models\WhatsAppConnection;
use App\Panel\Visibility;
use App\Support\BrandTokens;
use App\Support\PhoneNumber;
use App\WhatsApp\SyncTemplatesJob;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rule;

/**
 * "Sayfam": what visitors see on the Bio view, plus the tenant's booking settings.
 * Links only accept http(s) (no javascript: etc.); everything is escaped on output.
 */
class EditPage extends Page
{
    public const SLOT_STEPS = [5, 10, 15, 20, 30, 60];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaintBrush;

    protected static ?int $navigationSort = 5;

    /** Owner only (spec §5, Visibility): staff see their own appointments and customers, not the public page or booking rules. */
    public static function canAccess(): bool
    {
        return Visibility::isOwner();
    }

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('page.title');
    }

    public function getTitle(): string
    {
        return __('page.title');
    }

    private const TENANT_SETTINGS = [
        'booking_min_notice_minutes', 'booking_max_advance_days', 'booking_slot_step_minutes',
        'booking_attempts_per_hour', 'booking_max_open_per_phone', 'cancel_notice_hours', 'reschedule_max',
        'locale',
    ];

    public function mount(): void
    {
        $tenant = $this->tenant();
        $profile = TenantProfile::query()->firstOrNew([], ['headline' => $tenant->name]);

        $this->form->fill([
            ...$profile->only(['headline', 'bio', 'address', 'map_url', 'meeting_url', 'whatsapp_phone', 'theme_color']),
            'socials' => array_merge(array_fill_keys(['instagram', 'tiktok', 'youtube', 'facebook', 'website'], null), $profile->socials ?? []),
            'links' => $profile->links ?? [],
            'testimonials' => $profile->testimonials ?? [],
            ...$tenant->only(self::TENANT_SETTINGS),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $httpUrl = fn () => function (string $attribute, mixed $value, Closure $fail) {
            if (filled($value) && ! preg_match('#^https?://[^\s]+$#i', (string) $value)) {
                $fail(__('page.validation.url'));
            }
        };

        return $schema->statePath('data')->components([
            Section::make(__('page.sections.profile'))->columns(2)->schema([
                TextInput::make('headline')->label(__('page.fields.headline'))->maxLength(120)->columnSpanFull(),
                Textarea::make('bio')->label(__('page.fields.bio'))->rows(4)->maxLength(1000)->columnSpanFull(),
                TextInput::make('address')->label(__('page.fields.address'))->maxLength(200),
                TextInput::make('map_url')->label(__('page.fields.map_url'))->maxLength(500)->rule($httpUrl),
                TextInput::make('meeting_url')->label(__('page.fields.meeting_url'))->helperText(__('page.help.meeting_url'))->maxLength(500)->rule($httpUrl),
                TextInput::make('whatsapp_phone')->label(__('page.fields.whatsapp'))->tel()
                    ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) {
                        if (filled($value) && PhoneNumber::normalize((string) $value) === null) {
                            $fail(__('appointments.validation.phone'));
                        }
                    })
                    ->dehydrateStateUsing(fn (?string $state) => blank($state) ? null : PhoneNumber::normalize($state)),
                // Brand book: a fixed, contrast-checked list (docs/brand/tokens.json), no free colour picker.
                Select::make('theme_color')->label(__('page.fields.theme_color'))->placeholder(BrandTokens::tenantThemes()['cini']['name'])
                    ->options(collect(BrandTokens::tenantThemes())->map(fn (array $t, string $id) => '<span style="display:inline-block;width:.85em;height:.85em;border-radius:var(--radius-pill);vertical-align:-.1em;margin-inline-end:.4em;background:'.$t['light']['bukla'].'"></span>'.e($t['name']))->all())
                    ->allowHtml()->native(false),
                Select::make('locale')->label(__('page.fields.locale'))->helperText(__('page.help.locale'))->required()
                    ->selectablePlaceholder(false)->options(EditProfile::localeOptions())->rule(Rule::in(config('bukla.locales'))),
            ]),
            Section::make(__('page.sections.socials'))->columns(2)->schema(
                collect(['instagram', 'tiktok', 'youtube', 'facebook', 'website'])
                    ->map(fn (string $n) => TextInput::make("socials.{$n}")->label(__("public.socials.{$n}"))->maxLength(500)->rule($httpUrl))
                    ->all()
            ),
            Section::make(__('page.sections.links'))->schema([
                Repeater::make('links')->hiddenLabel()->columns(2)->defaultItems(0)->reorderable()->maxItems(20)
                    ->addActionLabel(__('page.actions.add_link'))
                    ->schema([
                        TextInput::make('label')->label(__('page.fields.link_label'))->required()->maxLength(60),
                        TextInput::make('url')->label(__('page.fields.link_url'))->required()->maxLength(500)->rule($httpUrl),
                    ]),
            ]),
            Section::make(__('page.sections.testimonials'))->schema([
                Repeater::make('testimonials')->hiddenLabel()->columns(3)->defaultItems(0)->maxItems(10)
                    ->addActionLabel(__('page.actions.add_testimonial'))
                    ->schema([
                        TextInput::make('author')->label(__('page.fields.author'))->required()->maxLength(60),
                        Textarea::make('text')->label(__('page.fields.text'))->required()->maxLength(400)->rows(2),
                        Select::make('rating')->label(__('page.fields.rating'))->options(array_combine(range(1, 5), range(1, 5)))->default(5),
                    ]),
            ]),
            Section::make(__('page.sections.booking'))->columns(3)->schema([
                TextInput::make('booking_min_notice_minutes')->label(__('page.fields.min_notice'))->suffix(__('offers.minutes'))
                    ->required()->integer()->minValue(0)->maxValue(10080),
                TextInput::make('booking_max_advance_days')->label(__('page.fields.max_advance'))->suffix(__('page.days'))
                    ->required()->integer()->minValue(1)->maxValue(365),
                Select::make('booking_slot_step_minutes')->label(__('page.fields.slot_step'))->required()
                    ->options(array_combine(self::SLOT_STEPS, array_map(fn ($m) => "{$m} ".__('offers.minutes'), self::SLOT_STEPS))),
                TextInput::make('booking_max_open_per_phone')->label(__('page.fields.max_open_per_phone'))
                    ->helperText(__('page.help.max_open_per_phone'))->required()->integer()->minValue(1)->maxValue(20),
                TextInput::make('booking_attempts_per_hour')->label(__('page.fields.attempts_per_hour'))
                    ->helperText(__('page.help.attempts_per_hour'))->required()->integer()->minValue(1)->maxValue(50),
                TextInput::make('cancel_notice_hours')->label(__('page.fields.cancel_notice_hours'))->suffix(__('page.hours'))
                    ->helperText(__('page.help.cancel_notice_hours'))->required()->integer()->minValue(0)->maxValue(168),
                TextInput::make('reschedule_max')->label(__('page.fields.reschedule_max'))
                    ->helperText(__('page.help.reschedule_max'))->required()->integer()->minValue(0)->maxValue(5),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label(__('common.save'))->submit('save')])]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('view')->label(__('page.actions.view'))->color('gray')
                ->url(fn () => url('/'.$this->tenant()->slug))->openUrlInNewTab(),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $tenant = $this->tenant();

        $profile = TenantProfile::query()->firstOrNew();
        $profile->fill([
            ...collect($data)->only(['headline', 'bio', 'address', 'map_url', 'meeting_url', 'whatsapp_phone', 'theme_color'])->all(),
            'socials' => array_filter($data['socials'] ?? []),
            'links' => array_values($data['links'] ?? []),
            'testimonials' => array_values($data['testimonials'] ?? []),
        ])->save();

        $tenant->update(collect($data)->only(self::TENANT_SETTINGS)->all());

        // Messages go out in the page language: its templates need creating (statuses are kept per language).
        if ($tenant->wasChanged('locale') && WhatsAppConnection::query()->first()?->isConnected()) {
            SyncTemplatesJob::dispatch($tenant->id);
        }

        Notification::make()->success()->title(__('page.saved'))->send();
    }

    private function tenant(): Tenant
    {
        return Filament::getTenant();
    }
}
