<?php

namespace App\Filament\Esnaf\Resources\StaffMembers\Pages;

use App\Filament\Esnaf\Resources\StaffMembers\StaffMemberResource;
use App\Tenancy\StaffLimit;
use Filament\Facades\Filament;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateStaffMember extends CreateRecord
{
    protected static string $resource = StaffMemberResource::class;

    /** Friendly early check; the database has the final word (see handleRecordCreation). */
    protected function beforeCreate(): void
    {
        if ($this->data['is_active'] ?? false) {
            app(StaffLimit::class)->assertCanActivate(Filament::getTenant(), 'data.is_active');
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        return app(StaffLimit::class)->guard(
            Filament::getTenant(),
            fn () => parent::handleRecordCreation($data),
            'data.is_active',
        );
    }
}
