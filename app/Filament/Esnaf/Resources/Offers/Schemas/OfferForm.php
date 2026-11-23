<?php

namespace App\Filament\Esnaf\Resources\Offers\Schemas;

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Enums\LocationMode;
use App\Enums\OfferType;
use App\Enums\PaymentMode;
use App\Models\Offer;
use App\Models\StaffMember;
use App\Support\DecimalInput;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class OfferForm
{
    /** What the esnaf can create. */
    public const TYPES = [OfferType::Service, OfferType::Package, OfferType::Membership, OfferType::Digital];

    public static function configure(Schema $schema): Schema
    {
        // Typed as TL ("350" / "350,50"), stored as kuruş.
        $money = fn (string $name, string $label) => TextInput::make($name)
            ->label($label)
            ->suffix('₺')
            ->regex(DecimalInput::PATTERN)
            ->validationMessages(['regex' => __('offers.validation.price')])
            ->formatStateUsing(fn ($state) => $state === null ? null : DecimalInput::money((int) $state))
            ->dehydrateStateUsing(fn ($state) => blank($state) ? null : DecimalInput::toHundredths((string) $state));

        $service = fn (Get $get): bool => ($get('type') ?? OfferType::Service->value) === OfferType::Service->value;
        $package = fn (Get $get): bool => $get('type') === OfferType::Package->value;
        $membership = fn (Get $get): bool => $get('type') === OfferType::Membership->value;

        return $schema->components([
            Section::make()->columns(2)->schema([
                self::typeField(),
                TextInput::make('name')->required()->maxLength(120)
                    ->label(fn (Get $get) => match ($get('type')) {
                        OfferType::Package->value => __('offers.fields.name_package'),
                        OfferType::Digital->value => __('offers.fields.name_digital'),
                        OfferType::Membership->value => __('offers.fields.name_membership'),
                        default => __('offers.fields.name'),
                    }),
                TextInput::make('category')->label(__('offers.fields.category'))->maxLength(60),
                Textarea::make('description')->label(__('offers.fields.description'))->rows(3)->maxLength(2000)->columnSpanFull(),
                FileUpload::make('image_path')->label(__('offers.fields.image'))->image()->disk('public')
                    ->directory('offers')->maxSize(2048)->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->columnSpanFull(),
            ]),
            Section::make(__('offers.sections.price_time'))->columns(2)->schema([
                $money('price_minor', __('offers.fields.price'))->required()
                    ->rule(fn (Get $get) => self::minChargeRule(fn () => ! $service($get) || $get('payment_mode') === PaymentMode::Full->value)),
                $money('compare_at_price_minor', __('offers.fields.compare_at_price')),
                TextInput::make('duration_minutes')->label(__('offers.fields.duration'))->suffix(__('offers.minutes'))
                    ->required()->integer()->minValue(5)->maxValue(600)->visible($service),
                TextInput::make('buffer_minutes')->label(__('offers.fields.buffer'))->suffix(__('offers.minutes'))
                    ->integer()->minValue(0)->maxValue(240)->default(0)->visible($service),
                Select::make('location_mode')->label(__('offers.fields.location'))->required()->default(LocationMode::InPerson->value)->visible($service)
                    ->options(collect(LocationMode::cases())->mapWithKeys(fn (LocationMode $m) => [$m->value => __("offers.locations.{$m->value}")])),
                Select::make('staffMembers')->label(__('offers.fields.staff'))->multiple()->preload()->visible($service)
                    ->relationship('staffMembers', 'name')
                    // A new service is bookable right away: every active staff member offers it unless changed.
                    ->default(fn () => StaffMember::query()->where('is_active', true)->pluck('id')->all()),
            ]),
            Section::make(fn (Get $get) => $membership($get) ? __('offers.sections.membership') : __('offers.sections.package'))->columns(2)
                ->visible(fn (Get $get) => $package($get) || $membership($get))->schema([
                    // A membership counts sessions per month; empty = unlimited.
                    TextInput::make('session_count')->integer()->minValue(1)->maxValue(100)->required($package)
                        ->label(fn (Get $get) => $membership($get) ? __('offers.fields.sessions_per_month') : __('offers.fields.session_count'))
                        ->helperText(fn (Get $get) => $membership($get) ? __('offers.help.sessions_per_month') : null),
                    TextInput::make('validity_days')->label(__('offers.fields.validity_days'))->suffix(__('page.days'))
                        ->required()->integer()->minValue(1)->maxValue(730)->default(90)->visible($package),
                    Select::make('packageServices')->label(__('offers.fields.package_services'))->multiple()->preload()->required()->columnSpanFull()
                        ->relationship('packageServices', 'name', fn (Builder $query) => $query->where('type', OfferType::Service->value)),
                ]),
            Section::make(__('offers.sections.file'))->visible(fn (Get $get) => $get('type') === OfferType::Digital->value)->schema([
                FileUpload::make('file_path')->label(__('offers.fields.file'))->required()
                    ->disk(fn () => config('bukla.digital_disk'))->visibility('private')
                    ->directory(fn () => 'digital/'.Filament::getTenant()?->getKey())
                    ->maxSize(fn () => config('bukla.digital_max_kb'))
                    ->acceptedFileTypes(fn () => config('bukla.digital_mime_types'))
                    ->storeFileNamesIn('file_name')
                    ->helperText(__('offers.help.file')),
            ]),
            self::paymentSection()->visible($service),
            Section::make()->columns(2)->schema([
                Toggle::make('is_active')->label(__('offers.fields.is_active'))->default(true),
                TextInput::make('sort')->label(__('offers.fields.sort'))->integer()->minValue(0)->maxValue(999)->default(0),
            ]),
        ]);
    }

    /**
     * Faz 4: services, session packages (and digital files, Task 5). Fixed once saved; packages
     * and files are sold online only, so they need payments and the plan's feature.
     */
    private static function typeField(): Select
    {
        $sellable = function (string $type): bool {
            $tenant = Filament::getTenant();
            $feature = OfferType::from($type)->feature();

            return $tenant !== null && $tenant->canAcceptPayments() && ($feature === null || app(Entitlements::class)->can($tenant, $feature));
        };

        return Select::make('type')->label(__('offers.fields.type'))->required()->live()->columnSpanFull()
            ->default(OfferType::Service->value)
            ->options(collect(self::TYPES)->mapWithKeys(fn (OfferType $t) => [$t->value => __("offers.types.{$t->value}")]))
            ->disabledOn('edit')
            ->disableOptionWhen(fn (string $value) => $value !== OfferType::Service->value && ! $sellable($value))
            ->helperText(fn (string $operation) => $operation === 'create' && ! $sellable(OfferType::Package->value) ? __('offers.help.enable_sales') : null)
            // A disabled option can still be forced from the browser: check on the server too.
            ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) use ($sellable) {
                if ($value !== OfferType::Service->value && ! $sellable((string) $value)) {
                    $fail(__('offers.help.enable_sales'));
                }
            });
    }

    /**
     * Faz 3: full payment or a deposit (fixed amount or a share of the price), only once the
     * tenant can take payments. Paid options stay visible but disabled so the esnaf knows they exist.
     */
    private static function paymentSection(): Section
    {
        $deposit = fn (Get $get): bool => $get('payment_mode') === PaymentMode::Deposit->value;
        $canPay = fn (): bool => (bool) Filament::getTenant()?->canAcceptPayments();

        return Section::make(__('offers.sections.payment'))->columns(2)->schema([
            Select::make('payment_mode')->label(__('offers.fields.payment_mode'))->required()->live()
                ->default(PaymentMode::Unpaid->value)
                ->options(collect(PaymentMode::cases())->mapWithKeys(fn (PaymentMode $m) => [$m->value => __("offers.payment_modes.{$m->value}")]))
                ->disableOptionWhen(fn (string $value) => $value !== PaymentMode::Unpaid->value && ! $canPay())
                ->helperText(fn () => $canPay() ? null : __('offers.help.enable_payments'))
                // A disabled option can still be forced from the browser: check on the server too.
                ->rule(fn () => function (string $attribute, mixed $value, Closure $fail) use ($canPay) {
                    if ($value !== PaymentMode::Unpaid->value && ! $canPay()) {
                        $fail(__('offers.help.enable_payments'));
                    }
                }),
            Radio::make('deposit_type')->label(__('offers.fields.deposit_type'))->inline()->live()
                ->options(['amount' => __('offers.deposit_types.amount'), 'percent' => __('offers.deposit_types.percent')])
                ->default('amount')->visible($deposit)
                ->afterStateHydrated(fn (Radio $component, ?Offer $record) => $component->state($record?->deposit_bps !== null ? 'percent' : 'amount')),
            TextInput::make('deposit_minor')->label(__('offers.fields.deposit_amount'))->suffix('₺')
                ->visible(fn (Get $get) => $deposit($get) && $get('deposit_type') !== 'percent')
                ->required(fn (Get $get) => $deposit($get) && $get('deposit_type') !== 'percent')
                ->regex(DecimalInput::PATTERN)->validationMessages(['regex' => __('offers.validation.price')])
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                    if (blank($value) || preg_match(DecimalInput::PATTERN, (string) $value) !== 1) {
                        return;
                    }
                    $minor = DecimalInput::toHundredths((string) $value);
                    $priceText = (string) $get('price_minor');
                    $price = preg_match(DecimalInput::PATTERN, $priceText) === 1 ? DecimalInput::toHundredths($priceText) : null;
                    if ($minor < config('payments.min_charge_minor') || ($price !== null && $minor >= $price)) {
                        $fail(__('offers.validation.deposit_amount'));
                    }
                })
                ->formatStateUsing(fn ($state) => $state === null ? null : DecimalInput::money((int) $state))
                ->dehydrateStateUsing(fn ($state) => blank($state) ? null : DecimalInput::toHundredths((string) $state)),
            TextInput::make('deposit_bps')->label(__('offers.fields.deposit_percent'))->suffix('%')
                ->visible(fn (Get $get) => $deposit($get) && $get('deposit_type') === 'percent')
                ->required(fn (Get $get) => $deposit($get) && $get('deposit_type') === 'percent')
                ->integer()->minValue(1)->maxValue(99)
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                    $priceText = (string) $get('price_minor');
                    if (blank($value) || ! is_numeric($value) || preg_match(DecimalInput::PATTERN, $priceText) !== 1) {
                        return;
                    }
                    $deposit = intdiv(DecimalInput::toHundredths($priceText) * (int) $value * 100 + 5000, 10000);
                    if ($deposit < config('payments.min_charge_minor')) {
                        $fail(__('offers.validation.deposit_amount'));
                    }
                })
                ->formatStateUsing(fn ($state) => $state === null ? null : (string) intdiv((int) $state, 100))
                ->dehydrateStateUsing(fn ($state) => blank($state) ? null : (int) $state * 100),
        ]);
    }

    /**
     * Hidden fields are not saved, so a value from an earlier choice could linger: keep only the
     * deposit value that applies (the DB requires exactly one for deposits, none otherwise).
     */
    public static function normalizePayment(array $data, ?OfferType $type = null): array
    {
        $offerType = $type?->value ?? $data['type'] ?? OfferType::Service->value;
        if ($offerType !== OfferType::Service->value) {
            // Packages and files: always paid in full online, never booked themselves.
            unset($data['deposit_type']);

            return ['payment_mode' => PaymentMode::Full->value, 'deposit_minor' => null, 'deposit_bps' => null,
                'duration_minutes' => null, 'buffer_minutes' => 0, 'location_mode' => null] + $data;
        }

        $type = $data['deposit_type'] ?? null;
        unset($data['deposit_type']);

        if (($data['payment_mode'] ?? PaymentMode::Unpaid->value) !== PaymentMode::Deposit->value) {
            return ['deposit_minor' => null, 'deposit_bps' => null] + $data;
        }

        return $type === 'percent'
            ? ['deposit_minor' => null] + $data
            : ['deposit_bps' => null] + $data;
    }

    /** Refuses amounts below the smallest online charge while $applies() is true. */
    private static function minChargeRule(Closure $applies): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($applies) {
            if ($applies() && filled($value) && preg_match(DecimalInput::PATTERN, (string) $value) === 1
                && DecimalInput::toHundredths((string) $value) < config('payments.min_charge_minor')) {
                $fail(__('offers.validation.min_charge'));
            }
        };
    }
}
