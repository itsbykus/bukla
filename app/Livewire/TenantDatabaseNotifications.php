<?php

namespace App\Livewire;

use Filament\Facades\Filament;
use Filament\Livewire\DatabaseNotifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * The panel bell, limited to the business being viewed: notifications follow the user, so an owner
 * of two businesses would otherwise see both. Mark-all and clear act on the same scoped query.
 */
class TenantDatabaseNotifications extends DatabaseNotifications
{
    public function getNotificationsQuery(): Builder|Relation
    {
        return parent::getNotificationsQuery()->where('data->tenant_id', (string) Filament::getTenant()?->getKey());
    }
}
