<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One customer phone talking to the tenant's own WhatsApp number with the booking assistant (Faz 10). */
class AiConversation extends Model
{
    use BelongsToTenant;

    protected $fillable = ['phone', 'paused_until', 'last_inbound_at'];

    protected function casts(): array
    {
        return ['paused_until' => 'immutable_datetime', 'last_inbound_at' => 'immutable_datetime'];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class);
    }

    public function isPaused(): bool
    {
        return $this->paused_until?->isFuture() === true;
    }
}
