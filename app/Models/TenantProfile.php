<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Public page content (Bio). One row per tenant. */
class TenantProfile extends Model
{
    use BelongsToTenant;

    protected $primaryKey = 'tenant_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'headline', 'bio', 'avatar_path', 'cover_path', 'theme_color', 'address', 'map_url',
        'whatsapp_phone', 'socials', 'links', 'testimonials',
    ];

    protected function casts(): array
    {
        return ['socials' => 'array', 'links' => 'array', 'testimonials' => 'array'];
    }
}
