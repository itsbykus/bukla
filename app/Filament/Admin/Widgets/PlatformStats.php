<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\TenantStatus;
use App\Models\Tenant;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Revenue indicators (commission, subscriptions) are added in Faz 3.
 */
class PlatformStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        return [
            Stat::make(__('admin.stats.active_tenants'), Tenant::where('status', TenantStatus::Active)->count()),
            Stat::make(__('admin.stats.new_this_month'), Tenant::where('created_at', '>=', now()->startOfMonth())->count()),
        ];
    }
}
