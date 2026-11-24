<?php

use App\Enums\AppointmentStatus;
use App\Filament\Esnaf\Resources\Customers\CustomerResource;
use App\Filament\Esnaf\Resources\Customers\Pages\EditCustomer;
use App\Filament\Esnaf\Resources\Customers\Pages\ListCustomers;
use App\Filament\Esnaf\Resources\Customers\RelationManagers\MessagesRelationManager;
use App\Filament\Esnaf\Resources\Customers\RelationManagers\NotesRelationManager;
use App\Filament\Esnaf\Resources\Customers\RelationManagers\PackagesRelationManager;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\CustomerMessage;
use App\Models\CustomerNote;
use App\Models\CustomerPackage;
use App\Models\StaffMember;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Livewire\livewire;

afterEach(fn () => Carbon::setTestNow());

function noteRm(Customer $customer)
{
    return livewire(NotesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => EditCustomer::class]);
}

it('stores notes encrypted and shows them newest first with their author', function () {
    [$tenant, , , $customer] = bookingFixture();
    $owner = actAsEsnafFor($tenant);

    noteRm($customer)->callTableAction('create', data: ['body' => 'Saç derisi hassas.'])->assertHasNoTableActionErrors();
    $this->travel(1)->minutes();
    noteRm($customer)->callTableAction('create', data: ['body' => 'Kısa kesim sever.'])->assertHasNoTableActionErrors();
    noteRm($customer)->assertSeeInOrder(['Kısa kesim sever.', 'Saç derisi hassas.'])->assertSee($owner->name);

    expect(DB::table('customer_notes')->pluck('body')->implode(' '))->not->toContain('hassas')
        ->and(CustomerNote::query()->latest('id')->first()->user_id)->toBe($owner->id);
    noteRm($customer)->assertTableActionDoesNotExist('edit')->assertTableActionDoesNotExist('delete');
});

it('hides other customers and their notes from staff', function () {
    Carbon::setTestNow('2027-01-04 06:00:00');
    [$tenant, $kadir, $offer, $theirs] = bookingFixture();
    [$ayse, $mine] = app(CurrentTenant::class)->run($tenant, function () use ($offer, $kadir) {
        $ayse = StaffMember::factory()->create(['name' => 'Ayşe']);
        $mine = Customer::factory()->create();
        foreach ([[$ayse, $mine], [$kadir, Customer::query()->where('id', '!=', $mine->id)->first()]] as [$staff, $customer]) {
            Appointment::factory()->create(['staff_member_id' => $staff->id, 'offer_id' => $offer->id, 'customer_id' => $customer->id,
                'starts_at' => '2027-01-05 07:00:00', 'ends_at' => '2027-01-05 07:30:00', 'blocked_until' => '2027-01-05 07:30:00']);
        }
        CustomerNote::create(['customer_id' => $mine->id, 'body' => 'Benim notum']);

        return [$ayse, $mine];
    });
    $staffUser = User::factory()->create();
    $staffUser->tenants()->attach($tenant, ['role' => 'staff']);
    app(CurrentTenant::class)->run($tenant, fn () => $ayse->update(['user_id' => $staffUser->id]));
    actAsEsnafFor($tenant);
    $this->actingAs($staffUser);

    livewire(ListCustomers::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs]);
    $this->get(CustomerResource::getUrl('edit', ['record' => $theirs], tenant: $tenant))->assertNotFound();
    $this->get(CustomerResource::getUrl('edit', ['record' => $mine], tenant: $tenant))->assertOk();
    noteRm($mine)->assertSee('Benim notum');
});

it('lists the customer\'s packages and messages', function () {
    $fx = packageFixture();
    ownedPackage($fx);
    $customer = app(CurrentTenant::class)->run($fx[0], function () {
        $customer = Customer::query()->where('phone', '+905321234567')->sole();
        CustomerMessage::factory()->create(['customer_id' => $customer->id, 'kind' => 'reminder', 'channel' => 'platform']);

        return $customer;
    });
    actAsEsnafFor($fx[0]);

    livewire(PackagesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => EditCustomer::class])
        ->assertSee('5 Seans Paketi')->assertSee('5/5');
    livewire(MessagesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => EditCustomer::class])
        ->assertSee(__('whatsapp.subjects.reminder'))->assertSee(__('customers.channels.platform'));
});

it('grants a package paid outside the platform', function () {
    $fx = packageFixture();
    $owner = actAsEsnafFor($fx[0]);
    $customer = $fx[3];

    livewire(PackagesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => EditCustomer::class])
        ->callTableAction('grant', data: ['offer_id' => $fx[4]->id])->assertHasNoTableActionErrors();

    $balance = CustomerPackage::sole();
    expect($balance->order_id)->toBeNull()->and($balance->granted_by)->toBe($owner->id)->and($balance->remaining())->toBe(5)
        ->and(CustomerPackage::query()->usableFor($fx[2], CarbonImmutable::now()->addDay())->whereKey($balance->id)->exists())->toBeTrue();
});

it('counts no-shows per customer', function () {
    [$tenant, $staff, $offer, $customer] = bookingFixture();
    app(CurrentTenant::class)->run($tenant, function () use ($staff, $offer, $customer) {
        foreach (['2027-01-01 07:00:00', '2027-01-02 07:00:00'] as $i => $utc) {
            Appointment::factory()->create(['staff_member_id' => $staff->id, 'offer_id' => $offer->id, 'customer_id' => $customer->id,
                'status' => $i === 0 ? AppointmentStatus::NoShow : AppointmentStatus::Completed,
                'starts_at' => $utc, 'ends_at' => CarbonImmutable::parse($utc)->addMinutes(30), 'blocked_until' => CarbonImmutable::parse($utc)->addMinutes(30)]);
        }
    });
    actAsEsnafFor($tenant);

    livewire(ListCustomers::class)->assertTableColumnStateSet('no_shows_count', 1, $customer);
});

it('erases a customer from the detail page', function () {
    [$tenant] = bookingFixture();
    actAsEsnafFor($tenant);
    $customer = Customer::factory()->create(['name' => 'Zeynep Kaya']);

    // Final review I-1: saving the form afterwards must not write the old name back.
    livewire(EditCustomer::class, ['record' => $customer->getRouteKey()])->callAction('erase')->assertHasNoActionErrors()
        ->call('save');

    expect($customer->fresh()->name)->toBe(__('kvkk.erased_name'))->and($customer->fresh()->email)->toBeNull();
});
