<?php

use Illuminate\Support\Facades\DB;

it('runs tests on PostgreSQL as a non-superuser role', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql');

    $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');

    expect($role->rolsuper)->toBeFalse()
        ->and($role->rolbypassrls)->toBeFalse();
});
