<?php

namespace App\Auth;

use App\Audit\AuditLogger;
use App\Enums\MembershipRole;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Login;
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
        if (self::active()) {
            self::stop(); // a view still open on another business ends (and is logged) first
        }

        Auth::guard('web')->login($owner); // fires Login, which drops any stale key; set it after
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
        session()->forget(self::KEY);
        // This browser only: logout() would cycle the owner's remember token and sign them out of their own phone.
        Auth::guard('web')->logoutCurrentDevice();
    }

    /** The key alone is not trusted: the superadmin it names must still be signed in on the admin guard. */
    public static function active(): bool
    {
        return session()->has(self::KEY) && Auth::guard('web')->check()
            && Auth::guard('admin')->id() === (int) session(self::KEY);
    }

    /** Listener for the web guard's Login: a real sign-in in this browser is never an impersonation. */
    public static function forgetOnLogin(Login $event): void
    {
        if ($event->guard === 'web') {
            session()->forget(self::KEY);
        }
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
