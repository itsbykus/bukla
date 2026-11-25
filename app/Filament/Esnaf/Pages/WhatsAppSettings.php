<?php

namespace App\Filament\Esnaf\Pages;

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Enums\Limit;
use App\Models\CustomerMessage;
use App\Models\Tenant;
use App\Models\WhatsAppConnection;
use App\WhatsApp\ConnectWhatsApp;
use App\WhatsApp\WhatsAppError;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
use InvalidArgumentException;

/**
 * Settings → "WhatsApp" (spec §9, §12): connect the tenant's own number with Embedded Signup
 * (WhatsApp Business app users keep their app: coexistence), see template approvals and what
 * happens while no number is connected, and set reminder times. Owner only.
 */
class WhatsAppSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?int $navigationSort = 21;

    protected static ?string $slug = 'whatsapp';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('whatsapp.title');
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
        return __('whatsapp.title');
    }

    public function mount(): void
    {
        $hours = $this->tenant()->reminder_hours ?? [];
        $this->form->fill(['reminder_first' => $hours[0] ?? null, 'reminder_second' => $hours[1] ?? null, 'ai_enabled' => (bool) $this->connection()?->ai_enabled]);
    }

    public function form(Schema $schema): Schema
    {
        $hour = fn (string $name, string $label) => TextInput::make($name)->label($label)->suffix(__('page.hours'))
            ->integer()->minValue(1)->maxValue(168)->nullable();

        return $schema->statePath('data')->components([
            Section::make(__('whatsapp.sections.reminders'))->description(__('whatsapp.help.reminders'))->columns(2)->schema([
                $hour('reminder_first', __('whatsapp.fields.reminder_first')),
                $hour('reminder_second', __('whatsapp.fields.reminder_second')),
            ]),
            // Faz 10: the booking assistant answers on the tenant's own number (Profesyonel).
            Section::make(__('assistant.title'))->description(__('assistant.help.toggle'))
                ->visible(fn () => app(Entitlements::class)->can($this->tenant(), Feature::AiWhatsappBooking))
                ->schema([Toggle::make('ai_enabled')->label(__('assistant.fields.enabled'))]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make(fn () => $this->statusText())->status(fn () => match ($this->connection()?->status) {
                'connected' => 'success',
                'disconnected' => 'danger',
                default => 'info',
            }),
            Html::make(fn () => view('filament.esnaf.whatsapp-connect', [
                'connected' => $this->connection()?->isConnected() === true,
                'fake' => config('whatsapp.driver') === 'fake',
                'appId' => config('whatsapp.app_id'),
                'configId' => config('whatsapp.config_id'),
                'graphVersion' => config('whatsapp.graph_version'),
                'templates' => $this->templateRows(),
            ])->render()),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label(__('common.save'))->submit('save')])]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('disconnect')->label(__('whatsapp.actions.disconnect'))->color('danger')
                ->requiresConfirmation()->modalDescription(__('whatsapp.disconnect_confirm'))
                ->visible(fn () => $this->connection()?->isConnected() === true)
                ->action(function () {
                    $this->connection()?->update([
                        'status' => 'disconnected', 'access_token' => null, 'last_error' => 'tenant', 'disconnected_at' => now(),
                    ]);
                }),
        ];
    }

    /** Called by the Embedded Signup popup (or the local test button) with what Meta returned. */
    public function complete(string $code, string $wabaId, ?string $phoneNumberId, bool $coexistence, ConnectWhatsApp $connect): void
    {
        try {
            $connect->handle($this->tenant(), $code, $wabaId, $phoneNumberId, $coexistence);
        } catch (WhatsAppError|InvalidArgumentException $e) {
            report($e);
            Notification::make()->danger()->title(__('whatsapp.errors.connect'))->send();

            return;
        }

        Notification::make()->success()->title(__('whatsapp.connected'))->send();
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $this->tenant()->update(['reminder_hours' => array_values(array_filter(
            [$data['reminder_first'] ?? null, $data['reminder_second'] ?? null],
            fn ($h) => $h !== null && $h !== '',
        ))]);
        if (app(Entitlements::class)->can($this->tenant(), Feature::AiWhatsappBooking)) {
            $this->connection()?->update(['ai_enabled' => (bool) ($data['ai_enabled'] ?? false)]);
        }

        Notification::make()->success()->title(__('whatsapp.saved'))->send();
    }

    private function statusText(): string
    {
        $connection = $this->connection();
        if ($connection?->isConnected()) {
            return __('whatsapp.status.connected', ['phone' => $connection->display_phone]);
        }

        $rule = self::ruleText($this->tenant());

        return ($connection?->status === 'disconnected' && $connection->last_error !== 'tenant'
            ? __('whatsapp.status.broken', ['reason' => $connection->last_error])
            : __('whatsapp.status.not_connected')).' '.$rule;
    }

    /** Where notifications go while the tenant's own number is not connected (also the panel banner). */
    public static function ruleText(Tenant $tenant): string
    {
        $entitlements = app(Entitlements::class);

        return $entitlements->can($tenant, Feature::PlatformWhatsappFallback)
            ? __('whatsapp.rule.platform', [
                'count' => CustomerMessage::platformCountThisMonth($tenant),
                'limit' => (int) $entitlements->limit($tenant, Limit::PlatformWhatsappMessages),
            ])
            : __('whatsapp.rule.email');
    }

    /** @return list<array{name: string, text: string, status: string}> */
    private function templateRows(): array
    {
        $connection = $this->connection();
        $locale = $this->tenant()->locale;

        return collect(config('whatsapp.templates'))->except('otp')->map(fn (array $t, string $kind) => [
            'name' => __("whatsapp.subjects.{$kind}"),
            'text' => preg_replace_callback('/\{\{(\d+)\}\}/', fn ($m) => __('whatsapp.samples.'.$kind)[(int) $m[1] - 1] ?? '…', __("whatsapp.templates.{$kind}")),
            'status' => __('whatsapp.template_status.'.($connection?->templateStatus($t['name'], $locale) ?? 'none')),
        ])->values()->all();
    }

    private function connection(): ?WhatsAppConnection
    {
        return WhatsAppConnection::query()->first();
    }

    private function tenant(): Tenant
    {
        return Filament::getTenant();
    }
}
