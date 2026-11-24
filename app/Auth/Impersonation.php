<?php

namespace App\Auth;

use App\Audit\AuditLogger;
use App\Enums\MembershipRole;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * "Esnafın gözünden görüntüleme" (spec §12): a superadmin opens the esnaf panel as the tenant's
 * first owner, for support. The admin session stays signed in next to it (same session, other
 * guard). Start, end and every record changed meanwhile go to the audit trail, the superadmin as actor.
 */
final class Impersonation
{
    public const KEY = 'impersonator_id';

    public static function start(User $admin, Tenant $tenant): User
    {
        if (! $admin->is_superadmin) {
            throw new AuthorizationException;
        }
        $owner = $tenant->users()->wherePivot('role', MembershipRole::Owner->value)->orderBy('memberships.id')->firstOrFail();

        Auth::guard('web')->login($owner);
        session()->put(self::KEY, $admin->id);
        app(AuditLogger::class)->log('impersonation.started', $tenant, ['owner_id' => $owner->id]);

        return $owner;
    }

    /** Signs the owner out of this browser only; the admin guard and the session itself stay. */
    public static function stop(): void
    {
        if (! session()->has(self::KEY)) {
            return;
        }
        $owner = Auth::guard('web')->user();
        if ($owner instanceof User) {
            app(AuditLogger::class)->log('impersonation.ended', $owner);
        }
        session()->forget(self::KEY); // first: logout() rewrites the owner's remember token, which is not a support change
        Auth::guard('web')->logout();
    }

    public static function active(): bool
    {
        return session()->has(self::KEY) && Auth::guard('web')->check();
    }

    public static function impersonatorId(): ?int
    {
        return self::active() ? (int) session(self::KEY) : null;
    }

    /**
     * Listener for eloquent.created/updated/deleted: which record and which fields changed while
     * viewing. Field names only: values may be personal data or secrets.
     *
     * @param  array{0: Model}  $payload
     */
    public static function recordChange(string $event, array $payload): void
    {
        $model = $payload[0] ?? null;
        if (! $model instanceof Model || $model instanceof AuditLog || ! self::active()) {
            return;
        }
        $kind = str_starts_with($event, 'eloquent.created') ? 'created' : (str_starts_with($event, 'eloquent.updated') ? 'updated' : 'deleted');
        $fields = match ($kind) {
            'created' => array_keys($model->getAttributes()),
            'updated' => array_keys($model->getChanges()),
            'deleted' => [],
        };

        app(AuditLogger::class)->log('impersonation.change', $model, [
            'model' => $model::class, 'id' => (string) $model->getKey(), 'event' => $kind,
            'fields' => array_values(array_diff($fields, ['created_at', 'updated_at'])),
        ]);
    }
}
