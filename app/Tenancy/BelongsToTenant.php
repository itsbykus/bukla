<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every tenant-owned model. The table must also call Rls::enable() in its migration.
 * Writes always need a current tenant; tenant_id can never point elsewhere or change.
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model) {
            $tenantId = app(CurrentTenant::class)->id() ?? throw MissingTenantContext::forModel($model::class);
            $preset = $model->getAttribute('tenant_id');

            if ($preset !== null && $preset !== $tenantId) {
                throw CrossTenantWrite::forModel($model::class);
            }

            $model->setAttribute('tenant_id', $tenantId);
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('tenant_id')) {
                throw CrossTenantWrite::forModel($model::class);
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
