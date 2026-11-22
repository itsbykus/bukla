<?php

namespace App\Tenancy;

use App\Billing\Entitlements;
use App\Enums\Limit;
use App\Models\StaffMember;
use App\Models\Tenant;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Plan limit on active staff members (inactive ones do not count; null limit = unlimited). */
final class StaffLimit
{
    public function __construct(
        private readonly Entitlements $entitlements,
        private readonly CurrentTenant $current,
    ) {}

    public function canAdd(Tenant $tenant): bool
    {
        $limit = $this->entitlements->limit($tenant, Limit::Staff);

        return $limit === null || $this->activeCount($tenant) < $limit;
    }

    /** @param string $field validation key (Filament forms use "data.is_active") */
    public function assertCanActivate(Tenant $tenant, string $field = 'is_active'): void
    {
        if (! $this->canAdd($tenant)) {
            throw ValidationException::withMessages([
                $field => __('staff.limit_reached', ['limit' => $this->entitlements->limit($tenant, Limit::Staff)]),
            ]);
        }
    }

    /**
     * Run a staff write; if the database refuses it for the plan limit (a concurrent save won
     * the last seat after our pre-check), report it as the same validation error.
     *
     * @template T
     *
     * @param  Closure(): T  $write
     * @return T
     */
    public function guard(Tenant $tenant, Closure $write, string $field = 'is_active'): mixed
    {
        try {
            return DB::transaction($write); // own savepoint: a refused write must not poison the caller's transaction
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'staff_limit_reached')) {
                throw ValidationException::withMessages([
                    $field => __('staff.limit_reached', ['limit' => $this->entitlements->limit($tenant, Limit::Staff)]),
                ]);
            }

            throw $e;
        }
    }

    private function activeCount(Tenant $tenant): int
    {
        return $this->current->run($tenant, fn () => StaffMember::where('is_active', true)->count());
    }
}
