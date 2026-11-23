<?php

namespace App\Filament\Esnaf\Resources\LedgerEntries\Pages;

use App\Filament\Esnaf\Resources\LedgerEntries\LedgerEntryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLedgerEntries extends ListRecords
{
    protected static string $resource = LedgerEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
