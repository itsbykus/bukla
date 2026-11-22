<?php

use Illuminate\Support\Facades\DB;

// Guard: a foreign key between two tenant tables must include tenant_id (FK checks ignore RLS).
it('scopes every foreign key between tenant tables by tenant_id', function () {
    $fks = collect(DB::select("
        select con.conname, child.relname as child, parent.relname as parent,
               array(select att.attname::text from unnest(con.conkey) k join pg_attribute att
                     on att.attrelid = con.conrelid and att.attnum = k) as columns
        from pg_constraint con
        join pg_class child on child.oid = con.conrelid
        join pg_class parent on parent.oid = con.confrelid
        where con.contype = 'f'
          and exists (select 1 from pg_attribute a where a.attrelid = con.conrelid and a.attname = 'tenant_id')
          and exists (select 1 from pg_attribute a where a.attrelid = con.confrelid and a.attname = 'tenant_id')
    "));

    expect($fks)->not->toBeEmpty();
    foreach ($fks as $fk) {
        expect(str_contains($fk->columns, 'tenant_id'))->toBeTrue("{$fk->child} → {$fk->parent} ({$fk->conname}) must include tenant_id");
    }
});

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
