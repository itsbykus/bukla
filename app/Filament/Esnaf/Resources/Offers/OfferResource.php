<?php

namespace App\Filament\Esnaf\Resources\Offers;

use App\Filament\Esnaf\Resources\Offers\Pages\CreateOffer;
use App\Filament\Esnaf\Resources\Offers\Pages\EditOffer;
use App\Filament\Esnaf\Resources\Offers\Pages\ListOffers;
use App\Filament\Esnaf\Resources\Offers\Schemas\OfferForm;
use App\Filament\Esnaf\Resources\Offers\Tables\OffersTable;
use App\Models\Offer;
use App\Panel\Visibility;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/** Faz 2: services only (packages, memberships and digital products come later). */
class OfferResource extends Resource
{
    protected static ?string $model = Offer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?int $navigationSort = 20;

    /** Owner only (spec §5, Visibility): staff see their own appointments and customers, not prices and products. */
    public static function canAccess(): bool
    {
        return Visibility::isOwner();
    }

    public static function getModelLabel(): string
    {
        return __('offers.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('offers.plural_label');
    }

    public static function form(Schema $schema): Schema
    {
        return OfferForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OffersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOffers::route('/'),
            'create' => CreateOffer::route('/create'),
            'edit' => EditOffer::route('/{record}/edit'),
        ];
    }
}
