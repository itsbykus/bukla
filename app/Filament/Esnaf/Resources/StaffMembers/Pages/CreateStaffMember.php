<?php

namespace App\Filament\Esnaf\Resources\StaffMembers\Pages;

use App\Filament\Esnaf\Resources\StaffMembers\StaffMemberResource;
use App\Tenancy\StaffLimit;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;

class CreateStaffMember extends CreateRecord
{
    protected static string $resource = StaffMemberResource::class;

    protected function beforeCreate(): void
    {
        if ($this->data['is_active'] ?? false) {
            app(StaffLimit::class)->assertCanActivate(Filament::getTenant(), 'data.is_active');
        }
    }
}
