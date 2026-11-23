<?php

namespace App\Filament\Esnaf\Resources\Customers\RelationManagers;

use App\Enums\OfferType;
use App\Models\CustomerPackage;
use App\Models\Offer;
use App\Panel\Visibility;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The customer's session balances. "Paket tanımla" (owner) opens a balance for a package paid
 * outside the platform (cash, transfer): no order, the granting user is kept.
 */
class PackagesRelationManager extends RelationManager
{
    protected static string $relationship = 'packages';

    protected static function getModelLabel(): ?string
    {
        return __('customers.packages.model');
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('customers.packages.title');
    }

    public function table(Table $table): Table
    {
        $tz = Filament::getTenant()->timezone;

        return $table
            ->emptyStateHeading(__('customers.packages.empty'))->emptyStateDescription(null)
            ->defaultSort('expires_at', 'desc')
            ->columns([
                TextColumn::make('offer.name')->label(__('customers.packages.name')),
                TextColumn::make('sessions')->label(__('customers.packages.left'))
                    ->state(fn (CustomerPackage $record) => $record->remaining() === null ? __('customers.packages.unlimited') : "{$record->remaining()}/{$record->sessions_total}"),
                TextColumn::make('expires_at')->label(__('customers.packages.expires'))
                    ->formatStateUsing(fn ($state) => $state->setTimezone($tz)->format('d.m.Y')),
                TextColumn::make('source')->label(__('customers.packages.source'))
                    ->state(fn (CustomerPackage $record) => __($record->order_id ? 'customers.packages.bought' : 'customers.packages.granted')),
            ])
            ->headerActions([
                Action::make('grant')->label(__('customers.packages.grant'))
                    ->visible(fn () => Visibility::isOwner())
                    ->modalSubmitActionLabel(__('customers.packages.grant_submit'))
                    ->schema([
                        Select::make('offer_id')->label(__('customers.packages.name'))->required()
                            ->options(fn () => Offer::query()->active()->where('type', OfferType::Package)->pluck('name', 'id')),
                    ])
                    ->action(function (array $data) {
                        $offer = Offer::query()->active()->where('type', OfferType::Package)->findOrFail($data['offer_id']);
                        CustomerPackage::create([
                            'customer_id' => $this->getOwnerRecord()->getKey(),
                            'offer_id' => $offer->id,
                            'sessions_total' => $offer->session_count,
                            'expires_at' => now()->addDays((int) $offer->validity_days),
                            'granted_by' => auth()->id(),
                        ]);
                    }),
            ]);
    }
}
