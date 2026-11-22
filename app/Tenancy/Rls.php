<?php

namespace App\Tenancy;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL row level security for tenant tables (second isolation layer).
 * Rows are visible only when `app.tenant_id` matches, or `app.bypass_rls` is 'on'.
 * With no setting at all, nothing is visible.
 */
final class Rls
{
    public static function enable(string $table): void
    {
        // Compare the column as-is (index-friendly); an empty setting becomes NULL → no rows.
        $condition = "current_setting('app.bypass_rls', true) = 'on' "
            ."OR tenant_id = nullif(current_setting('app.tenant_id', true), '')";

        DB::statement("ALTER TABLE \"{$table}\" ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE \"{$table}\" FORCE ROW LEVEL SECURITY");
        DB::statement("CREATE POLICY tenant_isolation ON \"{$table}\" USING ({$condition}) WITH CHECK ({$condition})");
    }

    public static function disable(string $table): void
    {
        DB::statement("DROP POLICY IF EXISTS tenant_isolation ON \"{$table}\"");
        DB::statement("ALTER TABLE \"{$table}\" NO FORCE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE \"{$table}\" DISABLE ROW LEVEL SECURITY");
    }

    public static function bypass(Closure $callback): mixed
    {
        $previous = self::isBypassed();
        self::setBypass(true);

        try {
            return $callback();
        } finally {
            self::setBypass($previous);
        }
    }

    /**
     * @internal Use bypass() for scoped access. Only the admin request middleware and the
     *           per-job isolation hooks set this directly.
     */
    public static function setBypass(bool $on): void
    {
        DB::select("select set_config('app.bypass_rls', ?, false)", [$on ? 'on' : 'off']);
    }

    public static function isBypassed(): bool
    {
        return (DB::selectOne("select current_setting('app.bypass_rls', true) as v")->v ?? '') === 'on';
    }
}
