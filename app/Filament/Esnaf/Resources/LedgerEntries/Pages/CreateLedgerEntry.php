<?php

namespace App\Filament\Esnaf\Resources\LedgerEntries\Pages;

use App\Filament\Esnaf\Resources\LedgerEntries\LedgerEntryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLedgerEntry extends CreateRecord
{
    protected static string $resource = LedgerEntryResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ['source' => 'manual'] + $data;
    }
}
