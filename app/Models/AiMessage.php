<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer's message or the assistant's answer; body encrypted at rest. */
class AiMessage extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['ai_conversation_id', 'wa_message_id', 'role', 'body'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'created_at' => 'immutable_datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}
