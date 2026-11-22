<?php

use App\Models\Tenant;
use App\Tenancy\BelongsToTenant;
use App\Tenancy\CrossTenantWrite;
use App\Tenancy\CurrentTenant;
use App\Tenancy\MissingTenantContext;
use App\Tenancy\Rls;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class RlsProbe extends Model
{
    use BelongsToTenant;

    protected $table = 'rls_probe';

    public $timestamps = false;

    protected $guarded = [];
}

beforeEach(function () {
    Schema::create('rls_probe', function (Blueprint $t) {
        $t->id();
        $t->char('tenant_id', 26);
        $t->string('v');
    });
    Rls::enable('rls_probe');

    [$this->a, $this->b] = [Tenant::factory()->create(), Tenant::factory()->create()];
});

it('scopes eloquent queries to the current tenant', function () {
    $ct = app(CurrentTenant::class);
    $ct->run($this->a, fn () => RlsProbe::create(['v' => 'A']));
    $ct->run($this->b, fn () => RlsProbe::create(['v' => 'B']));

    $ct->set($this->a);

    expect(RlsProbe::pluck('v')->all())->toBe(['A']);
});

it('fills tenant_id from the current tenant', function () {
    app(CurrentTenant::class)->set($this->b);

    expect(RlsProbe::create(['v' => 'x'])->tenant_id)->toBe($this->b->id);
});

it('refuses to create without a tenant context', function () {
    RlsProbe::create(['v' => 'x']);
})->throws(MissingTenantContext::class);

it('refuses a preset tenant_id that differs from the current tenant', function () {
    app(CurrentTenant::class)->set($this->a);

    RlsProbe::create(['v' => 'x', 'tenant_id' => $this->b->id]);
})->throws(CrossTenantWrite::class);

it('accepts a preset tenant_id equal to the current tenant', function () {
    app(CurrentTenant::class)->set($this->a);

    expect(RlsProbe::create(['v' => 'x', 'tenant_id' => $this->a->id])->tenant_id)->toBe($this->a->id);
});

it('refuses to move a row to another tenant', function () {
    app(CurrentTenant::class)->set($this->a);
    $row = RlsProbe::create(['v' => 'x']);

    $row->update(['tenant_id' => $this->b->id]);
})->throws(CrossTenantWrite::class);
