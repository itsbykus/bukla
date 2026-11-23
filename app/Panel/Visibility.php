<?php

namespace App\Panel;

use App\Models\StaffMember;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees what in the esnaf panel (spec §5): the owner sees everything; a staff user sees only
 * the appointments of the staff member linked to them, and the customers of those appointments.
 * A staff user with no linked staff member sees nothing. The one place this rule lives.
 */
final class Visibility
{
    public static function isOwner(?User $user = null): bool
    {
        $user ??= auth()->user();
        $tenant = Filament::getTenant();

        return $user instanceof User && $tenant instanceof Tenant && $user->isOwnerOf($tenant);
    }

    /** @return list<int> the staff member ids linked to the user in the current tenant */
    public static function staffIds(?User $user = null): array
    {
        $user ??= auth()->user();

        return $user ? StaffMember::query()->where('user_id', $user->id)->pluck('id')->all() : [];
    }

    public static function appointments(Builder $query, ?User $user = null): Builder
    {
        return self::isOwner($user) ? $query : $query->whereIn($query->qualifyColumn('staff_member_id'), self::staffIds($user));
    }

    public static function customers(Builder $query, ?User $user = null): Builder
    {
        if (self::isOwner($user)) {
            return $query;
        }
        $ids = self::staffIds($user);

        return $query->whereHas('appointments', fn (Builder $a) => $a->whereIn('staff_member_id', $ids));
    }
}
