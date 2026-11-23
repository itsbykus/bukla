<?php

namespace App\Filament\Esnaf\Pages;

use App\Models\GoogleConnection;
use App\Panel\Visibility;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Settings → "Google Takvim" (spec §8): each person connects their own Google account to their own
 * staff calendar. Busy times leave the offered slots; bookings are written to the calendar.
 */
class GoogleCalendarSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 23;

    protected static ?string $slug = 'google-takvim';

    public static function getNavigationLabel(): string
    {
        return __('google.title');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('payouts.group');
    }

    /** Anyone with a staff record of their own here: owner or staff. */
    public static function canAccess(): bool
    {
        return Filament::getTenant() !== null && Visibility::staffIds() !== [];
    }

    public function getTitle(): string
    {
        return __('google.title');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make(fn () => match ($this->connection()?->status) {
                'connected' => __('google.status.connected', ['email' => $this->connection()->google_email]),
                'disconnected' => __('google.status.disconnected'),
                default => __('google.status.none'),
            })->status(fn () => match ($this->connection()?->status) {
                'connected' => 'success',
                'disconnected' => 'danger',
                default => 'info',
            }),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connect')->label(fn () => $this->connection() ? __('google.reconnect') : __('google.connect'))
                ->url(fn () => route('google.connect', ['tenant' => Filament::getTenant()->slug]))
                ->visible(fn () => $this->connection()?->status !== 'connected'),
            Action::make('disconnect')->label(__('google.disconnect'))->color('danger')->requiresConfirmation()
                ->visible(fn () => $this->connection() !== null)
                ->action(fn () => $this->connection()?->delete()),
        ];
    }

    private function connection(): ?GoogleConnection
    {
        return GoogleConnection::query()->whereIn('staff_member_id', Visibility::staffIds())->first();
    }
}
