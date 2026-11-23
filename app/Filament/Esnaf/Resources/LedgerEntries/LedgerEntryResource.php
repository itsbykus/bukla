<?php

namespace App\Filament\Esnaf\Resources\LedgerEntries;

use App\Filament\Esnaf\Resources\LedgerEntries\Pages\CreateLedgerEntry;
use App\Filament\Esnaf\Resources\LedgerEntries\Pages\EditLedgerEntry;
use App\Filament\Esnaf\Resources\LedgerEntries\Pages\ListLedgerEntries;
use App\Models\LedgerEntry;
use App\Panel\Visibility;
use App\Support\DecimalInput;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * "Gelir ve gider" (spec §12 ön muhasebe): the esnaf's own lines next to the automatic ones from
 * platform sales. Automatic lines cannot be edited or deleted. Owner only.
 */
class LedgerEntryResource extends Resource
{
    protected static ?string $model = LedgerEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static ?int $navigationSort = 6;

    public static function getModelLabel(): string
    {
        return __('accounting.entry');
    }

    public static function getNavigationLabel(): string
    {
        return __('accounting.entries'); // Filament would title-case it to "Gelir Ve Gider"
    }

    public static function getPluralModelLabel(): string
    {
        return __('accounting.entries');
    }

    public static function canAccess(): bool
    {
        return Visibility::isOwner();
    }

    public static function canEdit(Model $record): bool
    {
        return Visibility::isOwner() && ! $record->isAutomatic();
    }

    public static function canDelete(Model $record): bool
    {
        return self::canEdit($record);
    }

    public static function form(Schema $schema): Schema
    {
        $manual = fn (string $type) => collect(config("accounting.categories.{$type}"))
            ->diff(config('accounting.automatic'))
            ->mapWithKeys(fn (string $c) => [$c => __("accounting.categories.{$c}")])->all();

        return $schema->components([
            Section::make()->columns(2)->schema([
                DatePicker::make('occurred_on')->label(__('accounting.fields.date'))->required()->native(false)->displayFormat('d.m.Y')
                    ->default(fn () => now(Filament::getTenant()->timezone)->format('Y-m-d')),
                Select::make('type')->label(__('accounting.fields.type'))->required()->live()
                    ->options(['income' => __('accounting.types.income'), 'expense' => __('accounting.types.expense')]),
                Select::make('category')->label(__('accounting.fields.category'))->required()
                    ->options(fn (Get $get) => $get('type') ? $manual($get('type')) : [])
                    ->in(fn (Get $get) => array_keys($get('type') ? $manual($get('type')) : [])),
                TextInput::make('amount_minor')->label(__('accounting.fields.amount'))->required()->suffix('₺')
                    ->regex(DecimalInput::PATTERN)->validationMessages(['regex' => __('offers.validation.price')])
                    ->formatStateUsing(fn ($state) => $state === null ? null : DecimalInput::money((int) $state))
                    ->dehydrateStateUsing(fn ($state) => DecimalInput::toHundredths((string) $state)),
                TextInput::make('description')->label(__('accounting.fields.description'))->maxLength(200)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $tenant = Filament::getTenant();

        return $table
            ->defaultSort('occurred_on', 'desc')
            ->columns([
                TextColumn::make('occurred_on')->label(__('accounting.fields.date'))->date('d.m.Y')->sortable(),
                TextColumn::make('type')->label(__('accounting.fields.type'))->badge()
                    ->formatStateUsing(fn (string $state) => __("accounting.types.{$state}"))
                    ->color(fn (string $state) => $state === 'income' ? 'success' : 'danger'),
                TextColumn::make('category')->label(__('accounting.fields.category'))->formatStateUsing(fn (string $state) => __("accounting.categories.{$state}")),
                TextColumn::make('description')->label(__('accounting.fields.description'))->placeholder('—'),
                TextColumn::make('amount_minor')->label(__('accounting.fields.amount'))
                    ->formatStateUsing(fn (int $state) => Money::of($state, $tenant->currency)->format(app()->getLocale())),
                TextColumn::make('source')->label(__('accounting.fields.source'))->formatStateUsing(fn (string $state) => __("accounting.sources.{$state}")),
            ])
            ->filters([
                SelectFilter::make('type')->label(__('accounting.fields.type'))
                    ->options(['income' => __('accounting.types.income'), 'expense' => __('accounting.types.expense')]),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (LedgerEntry $record) => ! $record->isAutomatic()),
                DeleteAction::make()->visible(fn (LedgerEntry $record) => ! $record->isAutomatic()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLedgerEntries::route('/'),
            'create' => CreateLedgerEntry::route('/create'),
            'edit' => EditLedgerEntry::route('/{record}/edit'),
        ];
    }
}
