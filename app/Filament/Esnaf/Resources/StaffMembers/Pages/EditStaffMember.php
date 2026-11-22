<?php

namespace App\Filament\Esnaf\Resources\StaffMembers\Pages;

use App\Filament\Esnaf\Resources\StaffMembers\StaffMemberResource;
use App\Tenancy\StaffLimit;
use Filament\Facades\Filament;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditStaffMember extends EditRecord
{
    protected static string $resource = StaffMemberResource::class;

    /** Re-activating counts against the plan limit; friendly early check, the database decides. */
    protected function beforeSave(): void
    {
        if (($this->data['is_active'] ?? false) && ! $this->record->is_active) {
            app(StaffLimit::class)->assertCanActivate(Filament::getTenant(), 'data.is_active');
        }
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return app(StaffLimit::class)->guard(
            Filament::getTenant(),
            fn () => parent::handleRecordUpdate($record, $data),
            'data.is_active',
        );
    }
}
