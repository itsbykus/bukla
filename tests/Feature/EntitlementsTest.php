<?php

use App\Billing\Entitlements;
use App\Enums\Feature;
use App\Enums\Limit;
use App\Models\Plan;
use App\Models\Tenant;
use Database\Seeders\PlanSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;

beforeEach(fn () => $this->seed(PlanSeeder::class));

it('seeds the spec prices and rates', function () {
    expect(Plan::orderBy('sort')->pluck('monthly_price_minor', 'code')->all())
        ->toBe(['baslangic' => 0, 'standart' => 29900, 'profesyonel' => 79900]);
    expect(Plan::orderBy('sort')->pluck('yearly_price_minor', 'code')->all())
        ->toBe(['baslangic' => 0, 'standart' => 299000, 'profesyonel' => 799000]);
    expect(Plan::orderBy('sort')->pluck('commission_bps', 'code')->all())
        ->toBe(['baslangic' => 800, 'standart' => 500, 'profesyonel' => 300]);
    expect(Plan::find('profesyonel')->own_provider_commission_bps)->toBe(0);
});

it('gates features by plan', function () {
    $e = app(Entitlements::class);
    $b = Tenant::factory()->create(['plan_code' => 'baslangic']);
    $s = Tenant::factory()->create(['plan_code' => 'standart']);
    $p = Tenant::factory()->create(['plan_code' => 'profesyonel']);

    expect($e->can($b, Feature::Memberships))->toBeFalse()
        ->and($e->can($s, Feature::Memberships))->toBeTrue()
        ->and($e->can($s, Feature::OwnPaymentProvider))->toBeFalse()
        ->and($e->can($p, Feature::OwnPaymentProvider))->toBeTrue()
        ->and($e->can($b, Feature::UnpaidBookings))->toBeTrue()
        ->and($e->can($b, Feature::PlatformWhatsappFallback))->toBeFalse()
        ->and($e->can($s, Feature::PlatformWhatsappFallback))->toBeTrue();

    expect([$e->limit($b, Limit::Staff), $e->limit($s, Limit::Staff), $e->limit($p, Limit::Staff)])
        ->toBe([1, 5, null]);
    expect([$e->limit($s, Limit::PlatformWhatsappMessages), $e->limit($p, Limit::PlatformWhatsappMessages)])
        ->toBe([300, 1000]);
});

it('returns commission rates including own provider', function () {
    $e = app(Entitlements::class);
    $p = Tenant::factory()->create(['plan_code' => 'profesyonel']);

    expect($e->commissionBps($p))->toBe(300)
        ->and($e->commissionBps($p, ownProvider: true))->toBe(0);
});

it('refuses own-provider commission on plans without the feature', function () {
    app(Entitlements::class)->commissionBps(Tenant::factory()->create(['plan_code' => 'standart']), ownProvider: true);
})->throws(LogicException::class);

it('reflects a price edited in the database without code changes', function () {
    Plan::find('standart')->update(['commission_bps' => 450]);

    expect(app(Entitlements::class)->commissionBps(Tenant::factory()->create(['plan_code' => 'standart'])))->toBe(450);
});

// The DB forbids unknown plan codes (FK, see HardeningTest); an unsaved model still fails loudly.
it('fails loudly for an unknown plan code', function () {
    app(Entitlements::class)->can(Tenant::factory()->make(['plan_code' => 'yok']), Feature::Memberships);
})->throws(ModelNotFoundException::class);
