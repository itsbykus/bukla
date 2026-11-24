<?php

namespace App\Models;

use App\Notifications\SupportReplied;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** A support conversation (spec §12): open (waiting for the platform), answered (waiting for the tenant) or closed. */
class SupportTicket extends Model
{
    use BelongsToTenant;

    protected $fillable = ['user_id', 'subject', 'status'];

    protected $attributes = ['status' => 'open'];

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Adds a message in the ticket's own tenant (the admin panel has none of its own). A platform
     * answer waits for the tenant and tells whoever opened the ticket; a tenant message, even on a
     * closed ticket, waits for the platform again.
     */
    public function reply(User $by, string $body, bool $fromPlatform): SupportMessage
    {
        return app(CurrentTenant::class)->run(Tenant::query()->findOrFail($this->tenant_id), function () use ($by, $body, $fromPlatform) {
            $message = DB::transaction(function () use ($by, $body, $fromPlatform) {
                $this->update(['status' => $fromPlatform ? 'answered' : 'open']);

                return $this->messages()->create(['user_id' => $by->id, 'body' => $body, 'from_platform' => $fromPlatform]);
            });
            if ($fromPlatform && $this->user !== null) {
                $this->user->notify(new SupportReplied($this->id, $this->tenant_id));
            }

            return $message;
        });
    }
}
