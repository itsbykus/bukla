<?php

namespace App\Filament\Esnaf\Pages;

use App\Billing\StartSubscription;
use App\Billing\SyncPlanPrices;
use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Payments\Data\BillingCustomer;
use App\Payments\PaymentProviderError;
use App\Payments\SubscriptionGateway;
use App\Support\Money;
use App\Support\PhoneNumber;
use App\Support\TurkishIds;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use LogicException;

/**
 * Settings → "Paketim": the tenant's own Bukla plan, paid monthly or yearly with a card the
 * provider keeps (spec §10, §11). Owner only. Changing period (monthly ↔ yearly) waits for Faz 7.
 */
class MyPlan extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?int $navigationSort = 21;

    protected static ?string $slug = 'paketim';

    /** @var array<string, mixed> */
    public ?array $data = [];

    /** The provider's form markup, rendered unescaped: locked so the browser can never set it. */
    #[Locked]
    public ?string $checkoutHtml = null;

    public static function getNavigationLabel(): string
    {
        return __('billing.title');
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
        return __('billing.title');
    }

    public function mount(): void
    {
        $user = auth()->user();
        $this->form->fill(['plan_code' => 'standart', 'interval' => BillingInterval::Monthly->value, 'email' => $user?->email]);
    }

    public function form(Schema $schema): Schema
    {
        $paid = Plan::query()->where('monthly_price_minor', '>', 0)->orderBy('sort')->get();
        $locale = app()->getLocale();

        return $schema->statePath('data')->components([
            Section::make(__('billing.choose'))->columns(2)->schema([
                Radio::make('plan_code')->label(__('billing.fields.plan'))->required()
                    ->options($paid->mapWithKeys(fn (Plan $p) => [$p->code => $p->localizedName()]))
                    ->descriptions($paid->mapWithKeys(fn (Plan $p) => [$p->code => __('billing.price_line', [
                        'monthly' => Money::of($p->monthly_price_minor, $p->currency)->format($locale),
                        'yearly' => Money::of($p->yearly_price_minor, $p->currency)->format($locale),
                    ])])),
                Radio::make('interval')->label(__('billing.fields.interval'))->required()
                    ->options([
                        BillingInterval::Monthly->value => __('billing.interval_options.monthly'),
                        BillingInterval::Yearly->value => __('billing.interval_options.yearly').' · '.__('billing.two_months_free'),
                    ]),
            ]),
            Section::make(__('billing.invoice'))->columns(2)->schema([
                TextInput::make('name')->label(__('payouts.fields.contact_name'))->required()->maxLength(80),
                TextInput::make('surname')->label(__('payouts.fields.contact_surname'))->required()->maxLength(80),
                TextInput::make('email')->label(__('payouts.fields.email'))->required()->email()->maxLength(120),
                TextInput::make('gsm_number')->label(__('payouts.fields.gsm_number'))->required()->tel()
                    ->rule(fn () => fn (string $a, mixed $v, Closure $fail) => PhoneNumber::normalize((string) $v) === null ? $fail(__('payouts.validation.phone')) : null)
                    ->dehydrateStateUsing(fn (?string $state) => blank($state) ? null : PhoneNumber::normalize($state)),
                TextInput::make('address')->label(__('payouts.fields.address'))->required()->maxLength(300)->columnSpanFull(),
                TextInput::make('city')->label(__('billing.fields.city'))->required()->maxLength(60),
                TextInput::make('identity_number')->label(__('billing.fields.identity_number'))->helperText(__('billing.help.identity_number'))
                    ->rule(fn () => fn (string $a, mixed $v, Closure $fail) => filled($v) && ! TurkishIds::isValidTckn((string) $v) && ! TurkishIds::isValidVkn((string) $v)
                        ? $fail(__('billing.validation.identity_number')) : null),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make(fn () => $this->statusText())->status(fn () => match ($this->subscription()?->status) {
                SubscriptionStatus::Active => 'success',
                SubscriptionStatus::PastDue => 'danger',
                SubscriptionStatus::Cancelled => 'warning',
                default => 'info',
            }),
            Html::make(fn () => $this->checkoutHtml ? view('payments.embedded-form', ['html' => $this->checkoutHtml])->render() : '')
                ->visible(fn () => $this->checkoutHtml !== null),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('subscribe')
                ->visible(fn () => $this->checkoutHtml === null && ! $this->hasOpenSubscription())
                ->footer([Actions::make([Action::make('subscribe')->label(__('billing.subscribe'))->submit('subscribe')])]),
        ]);
    }

    public function subscribe(StartSubscription $start): void
    {
        $data = $this->form->getState();

        try {
            $session = $start->handle(Filament::getTenant(), $data['plan_code'], BillingInterval::from($data['interval']), new BillingCustomer(
                $data['name'], $data['surname'], $data['email'], $data['gsm_number'],
                filled($data['identity_number'] ?? null) ? $data['identity_number'] : '11111111111',
                $data['address'], $data['city'],
            ));
        } catch (LogicException) {
            Notification::make()->danger()->title(__('billing.errors.already_subscribed'))->send();

            return;
        } catch (PaymentProviderError $e) {
            Notification::make()->danger()->title(__('billing.errors.provider', ['message' => $e->getMessage()]))->send();

            return;
        }

        $this->checkoutHtml = $session->formHtml;
    }

    protected function getHeaderActions(): array
    {
        $gateway = fn (): SubscriptionGateway => app(SubscriptionGateway::class);

        return [
            Action::make('changePlan')->label(__('billing.actions.change_plan'))
                ->visible(fn () => $this->subscription()?->status === SubscriptionStatus::Active)
                ->schema([
                    Select::make('plan_code')->label(__('billing.fields.plan'))->required()
                        ->options(fn () => Plan::query()->where('monthly_price_minor', '>', 0)->where('code', '!=', $this->subscription()?->plan_code)
                            ->orderBy('sort')->get()->mapWithKeys(fn (Plan $p) => [$p->code => $p->localizedName()])),
                ])
                ->action(function (array $data) use ($gateway) {
                    $subscription = $this->subscription();
                    $price = $this->currentPrice($data['plan_code'], $subscription->interval);

                    try {
                        $gateway()->changePlan((string) $subscription->provider_subscription_ref, $price->provider_plan_ref);
                    } catch (PaymentProviderError $e) {
                        Notification::make()->danger()->title(__('billing.errors.provider', ['message' => $e->getMessage()]))->send();

                        return;
                    }

                    $subscription->update(['plan_code' => $data['plan_code'], 'plan_price_id' => $price->id]);
                    Filament::getTenant()->update(['plan_code' => $data['plan_code']]);
                    Notification::make()->success()->title(__('billing.changed'))->send();
                }),
            Action::make('updateCard')->label(__('billing.actions.update_card'))->color('danger')
                ->visible(fn () => $this->subscription()?->status === SubscriptionStatus::PastDue)
                ->action(function () use ($gateway) {
                    $subscription = $this->subscription();
                    $session = $gateway()->startCardUpdate((string) $subscription->provider_customer_ref, (string) $subscription->provider_subscription_ref, route('subscription.return'));
                    $subscription->update(['provider_token' => $session->token]);
                    $this->checkoutHtml = $session->formHtml;
                }),
            Action::make('cancel')->label(__('billing.actions.cancel'))->color('gray')->requiresConfirmation()
                ->modalDescription(fn () => __('billing.cancel_note', ['date' => $this->periodEnd()]))
                ->visible(fn () => in_array($this->subscription()?->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true))
                ->action(function () use ($gateway) {
                    $subscription = $this->subscription();

                    try {
                        $gateway()->cancelSubscription((string) $subscription->provider_subscription_ref);
                    } catch (PaymentProviderError $e) {
                        Notification::make()->danger()->title(__('billing.errors.provider', ['message' => $e->getMessage()]))->send();

                        return;
                    }

                    $subscription->update(['status' => SubscriptionStatus::Cancelled, 'cancel_at_period_end' => true]);
                }),
        ];
    }

    private function statusText(): string
    {
        $s = $this->subscription();

        return match ($s?->status) {
            SubscriptionStatus::Active => __('billing.status.active', [
                'plan' => $s->plan->localizedName(), 'interval' => __("billing.intervals.{$s->interval->value}"), 'date' => $this->periodEnd(),
            ]),
            SubscriptionStatus::PastDue => __('billing.status.past_due', [
                'days' => max(0, config('payments.subscription.grace_days') - (int) $s->past_due_since->diffInDays(now())),
            ]),
            SubscriptionStatus::Cancelled => __('billing.status.cancelled', ['date' => $this->periodEnd()]),
            default => __('billing.status.free', ['plan' => Plan::find(Filament::getTenant()->plan_code)?->localizedName()]),
        };
    }

    private function periodEnd(): string
    {
        return (string) $this->subscription()?->current_period_end?->setTimezone(Filament::getTenant()->timezone)
            ->locale(app()->getLocale())->translatedFormat('j F Y');
    }

    private function currentPrice(string $planCode, BillingInterval $interval): PlanPrice
    {
        $find = fn () => PlanPrice::query()->where([
            'plan_code' => $planCode, 'interval' => $interval, 'provider' => (string) config('payments.driver'), 'is_current' => true,
        ])->first();

        if (($price = $find()) === null) {
            app(SyncPlanPrices::class)->handle();
            $price = $find() ?? throw new LogicException("No pricing plan for {$planCode}.");
        }

        return $price;
    }

    private function hasOpenSubscription(): bool
    {
        return $this->subscription() !== null;
    }

    /**
     * The subscription that still runs: active, past due, or cancelled by the esnaf but paid until
     * the period ends. Forms that never became active (declined, abandoned) do not count.
     */
    private function subscription(): ?Subscription
    {
        return Subscription::query()
            ->where(fn ($query) => $query->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])
                ->orWhere(fn ($query) => $query->where('status', SubscriptionStatus::Cancelled)->where('cancel_at_period_end', true)))
            ->latest('id')->first();
    }
}
