<?php

use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use App\Tenancy\Rls;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    Schema::create('rls_probe', function (Blueprint $t) {
        $t->id();
        $t->char('tenant_id', 26);
        $t->string('v');
    });
    Rls::enable('rls_probe');

    [$this->a, $this->b] = [Tenant::factory()->create(), Tenant::factory()->create()];

    Rls::bypass(fn () => DB::table('rls_probe')->insert([
        ['tenant_id' => $this->a->id, 'v' => 'A'],
        ['tenant_id' => $this->b->id, 'v' => 'B'],
    ]));
});

it('rls denies all rows when no tenant context', function () {
    expect(DB::table('rls_probe')->count())->toBe(0);
});

it('rls shows only the current tenant rows to raw queries', function () {
    app(CurrentTenant::class)->set($this->a);

    expect(DB::table('rls_probe')->pluck('v')->all())->toBe(['A']);
});

it('rls blocks writing a row for another tenant', function () {
    app(CurrentTenant::class)->set($this->a);

    // Savepoint keeps the outer test transaction usable after the expected failure.
    expect(fn () => DB::transaction(
        fn () => DB::table('rls_probe')->insert(['tenant_id' => $this->b->id, 'v' => 'X'])
    ))->toThrow(QueryException::class, 'row-level security');
});

it('bypass sees everything and restores afterwards', function () {
    expect(Rls::bypass(fn () => DB::table('rls_probe')->count()))->toBe(2)
        ->and(DB::table('rls_probe')->count())->toBe(0);
});

it('run() restores the previous tenant', function () {
    $ct = app(CurrentTenant::class);
    $ct->set($this->a);

    $ct->run($this->b, fn () => expect(DB::table('rls_probe')->pluck('v')->all())->toBe(['B']));

    expect($ct->id())->toBe($this->a->id)
        ->and(DB::table('rls_probe')->pluck('v')->all())->toBe(['A']);
});
