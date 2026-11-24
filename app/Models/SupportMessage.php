<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One message in a support ticket; from_platform marks the superadmin's answers. Shown escaped. */
class SupportMessage extends Model
{
    use BelongsToTenant;

    protected $fillable = ['user_id', 'body', 'from_platform'];

    protected function casts(): array
    {
        return ['from_platform' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
