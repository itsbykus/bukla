<?php

namespace App\Filament\Esnaf\Resources\StaffMembers\Pages;

use App\Filament\Esnaf\Resources\StaffMembers\StaffMemberResource;
use App\Tenancy\StaffLimit;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;

class EditStaffMember extends EditRecord
{
    protected static string $resource = StaffMemberResource::class;

    /** Re-activating an inactive staff member counts against the plan limit. */
    protected function beforeSave(): void
    {
        if (($this->data['is_active'] ?? false) && ! $this->record->is_active) {
            app(StaffLimit::class)->assertCanActivate(Filament::getTenant(), 'data.is_active');
        }
    }
}
