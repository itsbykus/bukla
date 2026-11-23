<?php

namespace App\Filament\Esnaf\Resources\Offers\Pages;

use App\Filament\Esnaf\Resources\Offers\OfferResource;
use App\Filament\Esnaf\Resources\Offers\Schemas\OfferForm;
use App\Models\Offer;
use App\Models\Order;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditOffer extends EditRecord
{
    protected static string $resource = OfferResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return OfferForm::normalizePayment($data, $this->getRecord()->type);
    }

    protected function getHeaderActions(): array
    {
        return [
            // Appointments, orders and package balances keep their history: an offer they reference cannot be deleted.
            DeleteAction::make()->hidden(fn (Offer $record): bool => $record->appointments()->exists()
                || Order::query()->where('offer_id', $record->id)->exists()),
        ];
    }
}
