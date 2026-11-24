<?php

namespace App\Filament\Esnaf\Pages;

use App\Auth\RequireOwnerMfa;
use App\Enums\PayoutProfileStatus;
use App\Enums\SubMerchantType;
use App\Models\PayoutProfile;
use App\Models\Tenant;
use App\Payments\Payouts\RegisterSubMerchant;
use App\Support\PhoneNumber;
use App\Support\TurkishIds;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Settings → "Ödeme alma": the tenant's payout details, registered with iyzico as a
 * marketplace sub-merchant (spec §10, §12). Owner only. Asked after setup, never at sign-up.
 */
class PayoutSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'odeme-alma';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('payouts.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('payouts.group');
    }

    public static function canAccess(): bool
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Tenant && (bool) auth()->user()?->isOwnerOf($tenant);
    }

    public function getTitle(): string
    {
        return __('payouts.title');
    }

    public function mount(): void
    {
        // Payout details (TCKN, IBAN) only behind two-step sign-in (spec §13).
        if (RequireOwnerMfa::missingBeforePayout()) {
            $this->redirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());

            return;
        }
        $profile = $this->profile();

        $this->form->fill($profile?->only([
            'type', 'contact_name', 'contact_surname', 'email', 'gsm_number', 'address',
            'identity_number', 'iban', 'tax_office', 'tax_number', 'legal_company_title',
        ]) ?? ['type' => SubMerchantType::Personal->value, 'email' => auth()->user()?->email]);
    }

    public function form(Schema $schema): Schema
    {
        $type = fn (Get $get): ?SubMerchantType => $get('type') instanceof SubMerchantType ? $get('type') : SubMerchantType::tryFrom((string) $get('type'));
        $company = fn (Get $get): bool => ! in_array($type($get), [null, SubMerchantType::Personal], true);
        $checksum = fn (callable $valid, string $message) => fn () => function (string $attribute, mixed $value, Closure $fail) use ($valid, $message) {
            if (filled($value) && ! $valid((string) $value)) {
                $fail($message);
            }
        };

        return $schema->statePath('data')->components([
            $this->statusCallout(),
            Section::make()->columns(2)->schema([
                Select::make('type')->label(__('payouts.fields.type'))->required()->live()->columnSpanFull()
                    ->options(collect(SubMerchantType::cases())->mapWithKeys(fn (SubMerchantType $t) => [$t->value => __("payouts.types.{$t->value}")]))
                    // iyzico does not accept a type change once the sub-merchant exists.
                    ->disabled(fn () => $this->profile()?->provider_key !== null)->dehydrated(),
                TextInput::make('contact_name')->label(__('payouts.fields.contact_name'))->required()->maxLength(80),
                TextInput::make('contact_surname')->label(__('payouts.fields.contact_surname'))->required()->maxLength(80),
                TextInput::make('email')->label(__('payouts.fields.email'))->required()->email()->maxLength(120),
                TextInput::make('gsm_number')->label(__('payouts.fields.gsm_number'))->required()->tel()
                    ->rule($checksum(fn (string $v) => PhoneNumber::normalize($v) !== null, __('payouts.validation.phone')))
                    ->dehydrateStateUsing(fn (?string $state) => blank($state) ? null : PhoneNumber::normalize($state)),
                Textarea::make('address')->label(__('payouts.fields.address'))->required()->maxLength(500)->rows(2)->columnSpanFull(),
                TextInput::make('identity_number')->label(__('payouts.fields.identity_number'))->required()
                    ->helperText(__('payouts.help.identity_number'))
                    ->rule($checksum(fn (string $v) => TurkishIds::isValidTckn($v), __('payouts.validation.tckn'))),
                TextInput::make('iban')->label(__('payouts.fields.iban'))->required()->placeholder('TR00 0000 0000 0000 0000 0000 00')
                    ->rule($checksum(fn (string $v) => TurkishIds::isValidIban(TurkishIds::compactIban($v)), __('payouts.validation.iban')))
                    ->dehydrateStateUsing(fn (?string $state) => TurkishIds::compactIban($state)),
                TextInput::make('legal_company_title')->label(__('payouts.fields.legal_company_title'))->maxLength(200)
                    ->visible($company)->required($company)->columnSpanFull(),
                TextInput::make('tax_office')->label(__('payouts.fields.tax_office'))->maxLength(80)
                    ->visible($company)->required($company),
                TextInput::make('tax_number')->label(__('payouts.fields.tax_number'))
                    ->visible($company)->required(fn (Get $get) => $type($get) === SubMerchantType::LimitedCompany)
                    ->rule($checksum(fn (string $v) => TurkishIds::isValidVkn($v), __('payouts.validation.vkn'))),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label(__('payouts.save'))->submit('save')])]),
        ]);
    }

    public function save(RegisterSubMerchant $register): void
    {
        $data = $this->form->getState();
        $profile = $this->profile() ?? new PayoutProfile;
        if ($profile->provider_key !== null) {
            unset($data['type']);
        }
        $profile->fill($data);
        $profile->save();

        $profile = $register->handle($profile);

        $profile->status === PayoutProfileStatus::Active
            ? Notification::make()->success()->title(__('payouts.saved'))->send()
            : Notification::make()->danger()->title(__('payouts.status.rejected', ['reason' => $profile->rejection_reason]))->send();
    }

    private function statusCallout(): Callout
    {
        return Callout::make(function () {
            $profile = $this->profile();

            return match ($profile?->status) {
                PayoutProfileStatus::Active => __('payouts.status.active'),
                PayoutProfileStatus::Rejected => __('payouts.status.rejected', ['reason' => $profile->rejection_reason]),
                default => __('payouts.status.draft'),
            };
        })->status(fn () => match ($this->profile()?->status) {
            PayoutProfileStatus::Active => 'success',
            PayoutProfileStatus::Rejected => 'danger',
            default => 'info',
        });
    }

    private function profile(): ?PayoutProfile
    {
        return PayoutProfile::query()->first();
    }
}
