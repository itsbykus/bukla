<?php

namespace App\Filament\Esnaf\Resources\Customers\Pages;

use App\Filament\Esnaf\Resources\Customers\CustomerResource;
use App\Models\Customer;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCustomer extends EditRecord
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Appointments keep their history: a record they reference cannot be deleted.
            DeleteAction::make()->hidden(fn (Customer $record): bool => $record->appointments()->exists()),
        ];
    }
}
