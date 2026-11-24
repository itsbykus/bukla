<?php

use App\Auth\Impersonation;
use App\Filament\Admin\Resources\Tenants\Pages\ListTenants;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use App\Filament\Esnaf\Pages\Today;
use App\Models\AuditLog;
use App\Models\Offer;
use App\Models\PushSubscription;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Database\Seeders\PlanSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\ModelNotFoundException;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->seed(PlanSeeder::class);
    [$this->tenant] = bookingFixture();
    // Two owners: the view opens as the first one.
    $this->owner = User::factory()->create(['name' => 'Kadir Usta']);
    $this->owner->tenants()->attach($this->tenant, ['role' => 'owner']);
    $later = User::factory()->create();
    $later->tenants()->attach($this->tenant, ['role' => 'owner']);
    $this->admin = User::factory()->create(['is_superadmin' => true]);
});

function viewAsOwner(): User
{
    test()->actingAs(test()->admin, 'admin');

    return Impersonation::start(test()->admin, test()->tenant);
}

it('only a superadmin can start viewing as the owner', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->admin, 'admin');

    livewire(ListTenants::class)->callTableAction('impersonate', $this->tenant)
        ->assertRedirect(Filament::getPanel('esnaf')->getUrl($this->tenant));

    expect(auth('web')->id())->toBe($this->owner->id)
        ->and(session(Impersonation::KEY))->toBe($this->admin->id)
        ->and(Impersonation::active())->toBeTrue();
    $log = AuditLog::query()->where('action', 'impersonation.started')->sole();
    expect($log->actor_id)->toBe($this->admin->id)->and($log->subject_id)->toBe($this->tenant->id);

    expect(fn () => Impersonation::start(User::factory()->create(), $this->tenant))->toThrow(AuthorizationException::class);
});

it('ending the view logs the owner out and keeps the admin session', function () {
    viewAsOwner();

    $this->post(route('impersonation.stop'))->assertRedirect(TenantResource::getUrl('index', panel: 'admin'));

    expect(auth('web')->guest())->toBeTrue()
        ->and(auth('admin')->id())->toBe($this->admin->id)
        ->and(session()->has(Impersonation::KEY))->toBeFalse()
        ->and(AuditLog::query()->where('action', 'impersonation.ended')->where('actor_id', $this->admin->id)->exists())->toBeTrue();
});

it('records changes made while viewing', function () {
    $offer = app(CurrentTenant::class)->run($this->tenant, fn () => Offer::query()->first());
    viewAsOwner();

    app(CurrentTenant::class)->run($this->tenant, fn () => $offer->update(['name' => 'Saç kesimi (yeni)']));

    $change = AuditLog::query()->where('action', 'impersonation.change')->sole();
    expect($change->actor_id)->toBe($this->admin->id)
        ->and($change->meta)->toBe(['model' => Offer::class, 'id' => (string) $offer->id, 'event' => 'updated', 'fields' => ['name']])
        ->and(json_encode($change->meta))->not->toContain('yeni');

    Impersonation::stop();
    app(CurrentTenant::class)->run($this->tenant, fn () => $offer->update(['name' => 'Saç kesimi']));
    expect(AuditLog::query()->where('action', 'impersonation.change')->count())->toBe(1);
});

it('shows the banner while viewing', function () {
    viewAsOwner();
    $this->get(Today::getUrl(panel: 'esnaf', tenant: $this->tenant))->assertOk()
        ->assertSee(__('admin.impersonation.banner', ['name' => 'Kadir Usta']))->assertSee(route('impersonation.stop'));

    Impersonation::stop();
    $this->actingAs($this->owner)->get(Today::getUrl(panel: 'esnaf', tenant: $this->tenant))->assertOk()
        ->assertDontSee(__('admin.impersonation.stop'));
});

it('does not register push while viewing', function () {
    viewAsOwner();
    $body = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'p256dh-key', 'auth' => 'auth-key']];

    $this->postJson('/panel/push', $body)->assertNoContent();

    expect(PushSubscription::count())->toBe(0);
});

it('does not open a tenant without an owner', function () {
    $empty = Tenant::factory()->create();

    expect(fn () => Impersonation::start($this->admin, $empty))->toThrow(ModelNotFoundException::class);
});

// Final review I-2: leaving the view must not sign the owner out of their own devices.
it('keeps the owner\'s remember-me token when the view ends', function () {
    $this->owner->forceFill(['remember_token' => 'owner-phone-token'])->save();
    viewAsOwner();

    Impersonation::stop();

    expect($this->owner->fresh()->remember_token)->toBe('owner-phone-token');
});

// Final review I-3: a second view ends the first; a stale key never credits someone else.
it('ends the previous view when a new one starts', function () {
    viewAsOwner();
    Impersonation::start($this->admin, $this->tenant);

    expect(AuditLog::query()->where('action', 'impersonation.started')->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'impersonation.ended')->count())->toBe(1);
});

it('does not trust an impersonation key without the superadmin signed in', function () {
    session()->put(Impersonation::KEY, $this->admin->id);
    $this->actingAs($this->owner);

    expect(Impersonation::active())->toBeFalse();
});

it('drops the impersonation key when someone signs in on the esnaf panel', function () {
    viewAsOwner();

    event(new Login('web', $this->owner, false));

    expect(session()->has(Impersonation::KEY))->toBeFalse();
});

it('turns the user menu logout into leaving the view', function () {
    viewAsOwner();
    Filament::setCurrentPanel('esnaf');
    Filament::setTenant($this->tenant);

    $logout = collect(Filament::getPanel('esnaf')->getUserMenuItems())->get('logout');

    expect($logout->getUrl())->toBe(route('impersonation.stop'));
});
