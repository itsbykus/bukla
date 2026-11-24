<?php

namespace App\Filament\Admin\Resources\WhatsAppConnections;

use App\Filament\Admin\Resources\WhatsAppConnections\Pages\ListWhatsAppConnections;
use App\Models\WhatsAppConnection;
use App\Tenancy\TenantScope;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "WhatsApp bağlantıları" (spec §12): every tenant's number, broken connections and the approval
 * state of each message template. The access token is never selected. The admin panel bypasses RLS.
 */
class WhatsAppConnectionResource extends Resource
{
    protected static ?string $model = WhatsAppConnection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?int $navigationSort = 40;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.system');
    }

    public static function getModelLabel(): string
    {
        return __('admin.whatsapp.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.whatsapp.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope(TenantScope::class)->with('tenant:id,name')
            ->select(['id', 'tenant_id', 'display_phone', 'status', 'last_error', 'templates', 'connected_at', 'disconnected_at', 'coexistence']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('tenant.name')->label(__('admin.orders.tenant'))->searchable(),
                TextColumn::make('display_phone')->label(__('admin.whatsapp.phone')),
                TextColumn::make('status')->label(__('admin.tenants.status'))->badge()
                    ->formatStateUsing(fn (string $state) => __("whatsapp.admin.{$state}"))
                    ->color(fn (string $state) => $state === 'connected' ? 'success' : 'danger'),
                TextColumn::make('last_error')->label(__('admin.whatsapp.last_error'))->placeholder('-'),
                TextColumn::make('templates')->label(__('admin.whatsapp.templates'))->listWithLineBreaks()
                    ->state(fn (WhatsAppConnection $record) => collect($record->templates ?? [])->map(fn (string $status, string $name) => "{$name} · {$status}")->values()->all()),
                TextColumn::make('connected_at')->label(__('admin.whatsapp.connected_at'))->dateTime('d.m.Y H:i', 'Europe/Istanbul'),
                TextColumn::make('disconnected_at')->label(__('admin.whatsapp.disconnected_at'))->dateTime('d.m.Y H:i', 'Europe/Istanbul')->placeholder('-'),
            ])
            ->filters([
                // Broken, not removed by the owner on purpose (same rule as the tenants list).
                Filter::make('broken')->label(__('whatsapp.admin.broken_filter'))
                    ->query(fn (Builder $query) => $query->where('status', 'disconnected')->where('last_error', '!=', 'tenant')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListWhatsAppConnections::route('/')];
    }
}
