<?php

use App\Audit\AuditLogger;
use App\Filament\Esnaf\Pages\RegisterTenant;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Livewire\livewire;

it('stores e-mails in lowercase', function () {
    expect(User::factory()->create(['email' => 'Ayse@Example.COM'])->email)->toBe('ayse@example.com');
});

it('rejects a second account that differs only by e-mail case at the database level', function () {
    User::factory()->create(['email' => 'ayse@example.com']);

    expect(fn () => DB::transaction(fn () => DB::table('users')->insert([
        'name' => 'x', 'email' => 'AYSE@example.com', 'password' => 'x',
    ])))->toThrow(QueryException::class);
});

it('refuses a tenant with an unknown plan code', function () {
    expect(fn () => DB::transaction(fn () => Tenant::factory()->create(['plan_code' => 'yok'])))
        ->toThrow(QueryException::class);
});

it('reports a slug taken between validation and insert as a form error', function () {
    Filament::setCurrentPanel('esnaf');
    $this->actingAs(User::factory()->create());

    // A concurrent registration inserts the same slug after validation, right before our INSERT.
    $raced = false;
    Tenant::creating(function (Tenant $tenant) use (&$raced) {
        if (! $raced && $tenant->slug === 'kadir') {
            $raced = true;
            DB::table('tenants')->insert([
                'id' => (string) Str::ulid(), 'name' => 'Rakip', 'slug' => 'kadir', 'profession' => 'berber',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    });

    livewire(RegisterTenant::class)
        ->fillForm(['name' => 'Kadir', 'profession' => 'berber', 'slug' => 'kadir'])
        ->call('register')
        ->assertHasFormErrors(['slug']);

    // Our registration did not go through (the simulated rival lives in our savepoint, so it is rolled back too).
    expect(Tenant::where('name', 'Kadir')->exists())->toBeFalse();
});

it('blocks updating or deleting audit rows but still lets a user be deleted', function () {
    $user = User::factory()->create();
    $tenant = Tenant::factory()->create();
    $this->actingAs($user);
    $log = app(AuditLogger::class)->log('test.action', $tenant);

    expect(fn () => DB::transaction(fn () => DB::table('audit_logs')->where('id', $log->id)->update(['action' => 'x'])))
        ->toThrow(QueryException::class, 'audit_logs_append_only');
    expect(fn () => DB::transaction(fn () => DB::table('audit_logs')->where('id', $log->id)->delete()))
        ->toThrow(QueryException::class, 'audit_logs_append_only');

    $user->delete();

    $row = DB::table('audit_logs')->where('id', $log->id)->first();
    expect($row)->not->toBeNull()
        ->and($row->actor_id)->toBeNull()
        ->and($row->action)->toBe('test.action');
});

it('restores the tenant setting after a rolled back transaction', function () {
    $current = app(CurrentTenant::class);
    [$a, $b] = [Tenant::factory()->create(), Tenant::factory()->create()];
    $current->set($a);

    try {
        DB::transaction(function () use ($current, $b) {
            $current->set($b);
            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
    }

    expect(DB::selectOne("select current_setting('app.tenant_id') as v")->v)->toBe($current->id())
        ->and($current->id())->toBe($b->id);
    $current->clear();
});
