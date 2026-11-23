<?php

namespace App\Filament\Esnaf\Resources\LedgerEntries\Pages;

use App\Filament\Esnaf\Resources\LedgerEntries\LedgerEntryResource;
use Filament\Resources\Pages\EditRecord;

class EditLedgerEntry extends EditRecord
{
    protected static string $resource = LedgerEntryResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return ['source' => 'manual'] + $data;
    }
}
