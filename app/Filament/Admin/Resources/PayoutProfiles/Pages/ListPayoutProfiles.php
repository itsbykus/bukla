<?php

namespace App\Filament\Admin\Resources\PayoutProfiles\Pages;

use App\Filament\Admin\Resources\PayoutProfiles\PayoutProfileResource;
use Filament\Resources\Pages\ListRecords;

class ListPayoutProfiles extends ListRecords
{
    protected static string $resource = PayoutProfileResource::class;
}
