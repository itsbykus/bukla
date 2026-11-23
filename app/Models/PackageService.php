<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Which services a session package covers. Tenant-owned pivot (tenant_id filled by BelongsToTenant). */
class PackageService extends Pivot
{
    use BelongsToTenant;

    protected $table = 'package_services';

    public $incrementing = true;

    public $timestamps = false;
}
