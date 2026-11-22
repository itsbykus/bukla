<?php

use Illuminate\Support\Facades\DB;

// Guard: every table with a tenant_id column must have forced RLS.
// memberships is global on purpose (needed at login, before a tenant is chosen).
it('enables forced RLS on every table that has a tenant_id column', function () {
    $tables = collect(DB::select("
        select c.relname as name, c.relrowsecurity as rls, c.relforcerowsecurity as force
        from pg_class c
        join pg_namespace n on n.oid = c.relnamespace
        join pg_attribute a on a.attrelid = c.oid and a.attname = 'tenant_id' and not a.attisdropped
        where n.nspname = 'public' and c.relkind = 'r'
    "));

    // Sanity: the query really finds tenant_id tables (memberships always has one).
    expect($tables->pluck('name'))->toContain('memberships');

    foreach ($tables->reject(fn ($t) => in_array($t->name, ['memberships'], true)) as $t) {
        expect([$t->name, $t->rls, $t->force])->toBe([$t->name, true, true]);
    }
});
