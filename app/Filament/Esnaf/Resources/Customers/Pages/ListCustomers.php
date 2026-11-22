<?php

namespace App\Filament\Esnaf\Resources\Customers\Pages;

use App\Filament\Esnaf\Resources\Customers\CustomerResource;
use Filament\Resources\Pages\ListRecords;

class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;
}
