<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Which staff members provide an offer. Tenant-owned pivot (tenant_id filled by BelongsToTenant). */
class OfferStaffMember extends Pivot
{
    use BelongsToTenant;

    protected $table = 'offer_staff_member';

    public $timestamps = false;
}
