<?php

namespace App\Filament\Esnaf\Pages;

use App\Models\InvoiceConnection;
use App\Panel\Visibility;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\Rule;

/**
 * Settings → "e-Arşiv fatura" (Faz 10): the owner connects their own Paraşüt company; every order paid
 * through Bukla then gets an e-arşiv invoice in the tenant's name, with the VAT rate chosen here.
 */
class InvoiceSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 24;

    protected static ?string $slug = 'e-arsiv';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('invoicing.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('payouts.group');
    }

    public static function canAccess(): bool
    {
        return Filament::getTenant() !== null && Visibility::isOwner();
    }

    public function getTitle(): string
    {
        return __('invoicing.title');
    }

    public function mount(): void
    {
        $connection = $this->connection();
        $this->form->fill(['vat_rate' => $connection->vat_rate ?? 20, 'auto_issue' => $connection->auto_issue ?? true]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Select::make('vat_rate')->label(__('invoicing.fields.vat_rate'))->helperText(__('invoicing.help.vat_rate'))->required()->selectablePlaceholder(false)
                ->options(collect(config('invoicing.vat_rates'))->mapWithKeys(fn (int $r) => [$r => "%{$r}"])->all())
                ->rule(Rule::in(config('invoicing.vat_rates'))),
            Toggle::make('auto_issue')->label(__('invoicing.fields.auto_issue'))->helperText(__('invoicing.help.auto_issue')),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make(fn () => match ($this->connection()?->status) {
                'connected' => __('invoicing.status.connected', ['company' => $this->connection()->company_name]),
                'disconnected' => __('invoicing.status.disconnected'),
                default => __('invoicing.status.none'),
            })->status(fn () => match ($this->connection()?->status) {
                'connected' => 'success',
                'disconnected' => 'danger',
                default => 'info',
            }),
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->visible(fn () => $this->connection()?->isConnected() === true)
                ->footer([Actions::make([Action::make('save')->label(__('common.save'))->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $this->connection()?->update(['vat_rate' => (int) $data['vat_rate'], 'auto_issue' => (bool) $data['auto_issue']]);
        Notification::make()->success()->title(__('invoicing.saved'))->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connect')->label(fn () => $this->connection() ? __('invoicing.reconnect') : __('invoicing.connect'))
                ->url(fn () => route('parasut.connect', ['tenant' => Filament::getTenant()->slug]))
                ->visible(fn () => $this->connection()?->isConnected() !== true),
            Action::make('disconnect')->label(__('invoicing.disconnect'))->color('danger')->requiresConfirmation()
                ->modalDescription(__('invoicing.disconnect_help'))
                ->visible(fn () => $this->connection()?->isConnected() === true)
                ->action(fn () => $this->connection()?->update(['status' => 'disconnected', 'access_token' => null, 'refresh_token' => null, 'token_expires_at' => null, 'last_error' => 'tenant'])),
        ];
    }

    private function connection(): ?InvoiceConnection
    {
        return InvoiceConnection::query()->first();
    }
}
