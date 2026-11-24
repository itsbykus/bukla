<?php

namespace App\Filament\Admin\Resources\AuditLogs;

use App\Filament\Admin\Resources\AuditLogs\Pages\ListAuditLogs;
use App\Models\AuditLog;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** "Sistem kayıtları ve işlem geçmişi" (spec §12): the append-only audit trail, read only. */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 42;

    public static function getNavigationGroup(): ?string
    {
        return __('admin.nav.system');
    }

    public static function getModelLabel(): string
    {
        return __('admin.audit.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.audit.plural_label');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('actor:id,email');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label(__('admin.audit.at'))->dateTime('d.m.Y H:i:s', 'Europe/Istanbul'),
                TextColumn::make('action')->label(__('admin.audit.action'))->searchable(),
                TextColumn::make('actor.email')->label(__('admin.audit.actor'))->placeholder('-'),
                TextColumn::make('subject_type')->label(__('admin.audit.subject'))
                    ->formatStateUsing(fn (AuditLog $record) => class_basename($record->subject_type).' #'.$record->subject_id),
                TextColumn::make('meta')->label(__('admin.audit.meta'))->wrap()
                    ->state(fn (AuditLog $record) => $record->meta ? json_encode($record->meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null)
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('action')->label(__('admin.audit.action'))
                    ->options(fn () => AuditLog::query()->distinct()->orderBy('action')->pluck('action')
                        ->mapWithKeys(fn (string $a) => [$a => $a])->put('impersonation', __('admin.audit.impersonation_all'))->all())
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        null, '' => $query,
                        'impersonation' => $query->where('action', 'like', 'impersonation.%'),
                        default => $query->where('action', $data['value']),
                    }),
                SelectFilter::make('actor_id')->label(__('admin.audit.actor'))->searchable()
                    ->options(fn () => User::query()->whereIn('id', AuditLog::query()->select('actor_id'))->pluck('email', 'id')->all()),
                Filter::make('between')->schema([
                    DatePicker::make('from')->label(__('admin.audit.from')),
                    DatePicker::make('until')->label(__('admin.audit.until')),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn (Builder $q, string $d) => $q->where('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn (Builder $q, string $d) => $q->where('created_at', '<', now()->parse($d)->addDay()))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLogs::route('/')];
    }
}
