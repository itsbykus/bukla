<?php

namespace App\Filament\Esnaf\Pages;

use App\Auth\RequireOwnerMfa;
use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Models\Tenant;
use App\Models\TenantPaymentAccount;
use App\Models\TenantProfile;
use App\Panel\Visibility;
use App\Payments\PaymentGateways;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Settings → "Kendi ödeme hesabım" (spec §10, Profesyonel): payments go straight to the tenant's own
 * iyzico or PayTR (Faz 10) account with no commission. Keys are checked with the provider before they
 * are kept and are never shown again (only the last four characters of the key). One row per provider;
 * connecting one retires the other, whose earlier orders keep refunding through it.
 */
class OwnPaymentSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?int $navigationSort = 21;

    protected static ?string $slug = 'kendi-odeme-hesabim';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('own_payment.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('payouts.group');
    }

    public static function canAccess(): bool
    {
        $tenant = Filament::getTenant();

        return Visibility::isOwner() && $tenant instanceof Tenant && app(Entitlements::class)->can($tenant, Feature::OwnPaymentProvider);
    }

    public function getTitle(): string
    {
        return __('own_payment.title');
    }

    /** Payment keys only behind two-step sign-in (spec §13). */
    public function mount(): void
    {
        if (RequireOwnerMfa::missingBeforePayout()) {
            $this->redirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
        }
        $this->form->fill(['provider' => TenantPaymentAccount::active()->provider ?? 'iyzico']);
    }

    public function form(Schema $schema): Schema
    {
        $iyzico = fn (Get $get) => $get('provider') !== 'paytr';
        $paytr = fn (Get $get) => $get('provider') === 'paytr';
        $secret = fn (string $name) => TextInput::make($name)->label(__("own_payment.fields.{$name}"))->maxLength(200)->password()->autocomplete('off');

        return $schema->statePath('data')->components([
            Select::make('provider')->label(__('own_payment.fields.provider'))->required()->live()->selectablePlaceholder(false)->default('iyzico')
                ->options(['iyzico' => __('own_payment.providers.iyzico'), 'paytr' => __('own_payment.providers.paytr')]),
            $secret('api_key')->required($iyzico)->visible($iyzico),
            $secret('secret_key')->required($iyzico)->visible($iyzico),
            TextInput::make('merchant_id')->label(__('own_payment.fields.merchant_id'))->helperText(__('own_payment.help.paytr_keys'))
                ->maxLength(20)->regex('/^\d+$/')->required($paytr)->visible($paytr)->autocomplete('off'),
            $secret('merchant_key')->required($paytr)->visible($paytr),
            $secret('merchant_salt')->required($paytr)->visible($paytr),
            Text::make(fn () => __('own_payment.help.paytr_notification', ['url' => route('webhooks.paytr')]))->visible($paytr),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make(fn () => ($account = TenantPaymentAccount::active())
                ? __('own_payment.status.connected', ['provider' => __("own_payment.providers.{$account->provider}"), 'last4' => mb_substr($account->api_key, -4)])
                : __('own_payment.status.none'))
                ->status(fn () => TenantPaymentAccount::active() ? 'success' : 'info'),
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label(__('own_payment.save'))->submit('save')])]),
            Actions::make([
                Action::make('remove')->label(__('own_payment.remove'))->color('danger')->requiresConfirmation()
                    ->modalDescription(__('own_payment.remove_help'))
                    ->visible(fn () => TenantPaymentAccount::active() !== null)
                    ->action(fn () => TenantPaymentAccount::query()->update(['removed_at' => now()])),
            ]),
        ]);
    }

    public function save(PaymentGateways $gateways): void
    {
        $data = $this->form->getState();
        $provider = $data['provider'] === 'paytr' ? 'paytr' : 'iyzico';
        $field = $provider === 'paytr' ? 'data.merchant_id' : 'data.api_key';
        $keys = $provider === 'paytr'
            ? ['merchant_id' => trim($data['merchant_id']), 'api_key' => trim($data['merchant_key']), 'secret_key' => trim($data['merchant_salt'])]
            : ['merchant_id' => null, 'api_key' => trim($data['api_key']), 'secret_key' => trim($data['secret_key'])];

        // The distance sales contract must name the seller; without a marketplace profile it reads Sayfam.
        if (! TenantProfile::query()->first()?->hasSellerContact()) {
            throw ValidationException::withMessages([$field => __('own_payment.errors.seller')]);
        }

        if (! $gateways->own(new TenantPaymentAccount(['provider' => $provider] + $keys))->verifyCredentials()) {
            throw ValidationException::withMessages([$field => __('own_payment.errors.invalid')]);
        }

        // One row per provider: replacing keys keeps the row; the other provider stops taking new orders.
        DB::transaction(function () use ($provider, $keys) {
            TenantPaymentAccount::query()->where('provider', '!=', $provider)->whereNull('removed_at')->update(['removed_at' => now()]);
            TenantPaymentAccount::query()->updateOrCreate(['provider' => $provider], $keys + ['verified_at' => now(), 'removed_at' => null]);
        });

        $this->form->fill(['provider' => $provider]);
        Notification::make()->success()->title(__('own_payment.saved'))->send();
    }
}
