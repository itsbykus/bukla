<?php

namespace App\Filament\Esnaf\Pages;

use App\Billing\Entitlements;
use App\Domains\VerifyDomain;
use App\Enums\Feature;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Panel\Visibility;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Settings → "Alan adı" (spec §6, §13): the tenant's own domain, proven by a DNS TXT record. Standart and up, owner only. */
class DomainSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?int $navigationSort = 22;

    protected static ?string $slug = 'alan-adi';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('domains.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('payouts.group');
    }

    public static function canAccess(): bool
    {
        $tenant = Filament::getTenant();

        return Visibility::isOwner() && $tenant instanceof Tenant && app(Entitlements::class)->can($tenant, Feature::CustomDomain);
    }

    public function getTitle(): string
    {
        return __('domains.title');
    }

    public function mount(): void
    {
        $this->form->fill(['domain' => $this->domain()?->domain]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            TextInput::make('domain')->label(__('domains.fields.domain'))->required()->maxLength(253)
                ->placeholder('salonum.com')->helperText(__('domains.help.domain')),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label(__('domains.save'))->submit('save')])]),
            Html::make(fn () => view('filament.esnaf.domain-steps', ['domain' => $this->domain()])->render())
                ->visible(fn () => $this->domain() !== null),
            Actions::make([
                Action::make('verify')->label(__('domains.verify'))->action('verify')
                    ->visible(fn () => $this->domain() !== null && $this->domain()->verified_at === null),
                Action::make('remove')->label(__('domains.remove'))->color('danger')->requiresConfirmation()
                    ->action(fn () => $this->domain()?->delete())->visible(fn () => $this->domain() !== null),
            ]),
        ]);
    }

    public function save(): void
    {
        $domain = TenantDomain::normalize((string) $this->form->getState()['domain']);
        if ($domain === null) {
            throw ValidationException::withMessages(['data.domain' => __('domains.errors.invalid')]);
        }

        $current = $this->domain();
        if ($current?->domain === $domain) {
            return;
        }

        // Only a proven name is taken: an unverified claim must not lock the real owner out.
        if (TenantDomain::verifiedElsewhere($domain)) {
            throw ValidationException::withMessages(['data.domain' => __('domains.errors.taken')]);
        }

        DB::transaction(function () use ($current, $domain) {
            $current?->delete();
            TenantDomain::create(['domain' => $domain, 'token' => Str::lower(Str::random(32))]);
        });

        $this->form->fill(['domain' => $domain]);
        Notification::make()->success()->title(__('domains.saved'))->send();
    }

    public function verify(VerifyDomain $verify): void
    {
        $domain = $this->domain();
        if ($domain === null) {
            return;
        }

        try {
            $verified = $verify->handle($domain);
        } catch (UniqueConstraintViolationException) {
            Notification::make()->danger()->title(__('domains.errors.taken'))->send();

            return;
        }

        $verified
            ? Notification::make()->success()->title(__('domains.verified'))->send()
            : Notification::make()->warning()->title(__('domains.not_verified'))->send();
    }

    private function domain(): ?TenantDomain
    {
        return TenantDomain::query()->first();
    }
}
