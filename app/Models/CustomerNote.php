<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A note about a customer (spec §5 "danışan notu"): encrypted, append-only, with its author. */
class CustomerNote extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'user_id', 'body'];

    protected function casts(): array
    {
        return ['body' => 'encrypted'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
