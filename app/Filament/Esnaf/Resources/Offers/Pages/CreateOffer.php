<?php

namespace App\Filament\Esnaf\Resources\Offers\Pages;

use App\Enums\OfferType;
use App\Enums\PaymentMode;
use App\Filament\Esnaf\Resources\Offers\OfferResource;
use App\Filament\Esnaf\Resources\Offers\Schemas\OfferForm;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;

class CreateOffer extends CreateRecord
{
    protected static string $resource = OfferResource::class;

    /** Priced in the tenant's currency; packages and files are forced to full payment (normalizePayment). */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return OfferForm::normalizePayment($data) + [
            'type' => OfferType::Service->value,
            'payment_mode' => PaymentMode::Unpaid->value,
            'currency' => Filament::getTenant()->currency,
        ];
    }
}
