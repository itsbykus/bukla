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
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Settings → "Kendi iyzico hesabım" (spec §10, Profesyonel): payments go straight to the tenant's
 * own iyzico merchant account with no commission. Keys are checked with iyzico before they are kept
 * and are never shown again (only the last four characters of the API key).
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
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            TextInput::make('api_key')->label(__('own_payment.fields.api_key'))->required()->maxLength(200)->password()->autocomplete('off'),
            TextInput::make('secret_key')->label(__('own_payment.fields.secret_key'))->required()->maxLength(200)->password()->autocomplete('off'),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make(fn () => ($account = TenantPaymentAccount::active())
                ? __('own_payment.status.connected', ['last4' => mb_substr($account->api_key, -4)])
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
        ['api_key' => $apiKey, 'secret_key' => $secretKey] = $this->form->getState();

        // The distance sales contract must name the seller; without a marketplace profile it reads Sayfam.
        if (! TenantProfile::query()->first()?->hasSellerContact()) {
            throw ValidationException::withMessages(['data.api_key' => __('own_payment.errors.seller')]);
        }

        if (! $gateways->own(new TenantPaymentAccount(['provider' => 'iyzico', 'api_key' => trim($apiKey), 'secret_key' => trim($secretKey)]))->verifyCredentials()) {
            throw ValidationException::withMessages(['data.api_key' => __('own_payment.errors.invalid')]);
        }

        // One row per tenant; replacing the keys keeps it (earlier orders are refunded with the latest keys).
        $account = TenantPaymentAccount::query()->first() ?? new TenantPaymentAccount(['provider' => 'iyzico']);
        $account->fill(['api_key' => trim($apiKey), 'secret_key' => trim($secretKey), 'verified_at' => now(), 'removed_at' => null])->save();

        $this->form->fill();
        Notification::make()->success()->title(__('own_payment.saved'))->send();
    }
}
