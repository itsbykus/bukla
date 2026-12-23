<?php

use App\Filament\Esnaf\Pages\EditPage;
use App\Filament\Esnaf\Resources\Offers\OfferResource;
use App\Filament\Esnaf\Resources\StaffMembers\StaffMemberResource;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Filament\Facades\Filament;

// Spec §5 (App\Panel\Visibility): staff see their own appointments and customers; prices, products, the team and the page are the owner's.
it('keeps offers, staff and the page settings to the owner', function () {
    [$tenant, $staffMember, $offer] = bookingFixture();
    $staff = User::factory()->create();
    $staff->tenants()->attach($tenant, ['role' => 'staff']);
    app(CurrentTenant::class)->run($tenant, fn () => $staffMember->update(['user_id' => $staff->id]));
    $this->actingAs($staff);
    Filament::setCurrentPanel('esnaf');
    Filament::setTenant($tenant);

    expect(OfferResource::canAccess())->toBeFalse()
        ->and(StaffMemberResource::canAccess())->toBeFalse()
        ->and(EditPage::canAccess())->toBeFalse();
    $this->get(OfferResource::getUrl('edit', ['record' => $offer], tenant: $tenant))->assertForbidden();
    $this->get(StaffMemberResource::getUrl('index', tenant: $tenant))->assertForbidden();
    $this->get(EditPage::getUrl(tenant: $tenant))->assertForbidden();

    actAsEsnafFor($tenant);
    expect(OfferResource::canAccess())->toBeTrue()
        ->and(StaffMemberResource::canAccess())->toBeTrue()
        ->and(EditPage::canAccess())->toBeTrue();
});
