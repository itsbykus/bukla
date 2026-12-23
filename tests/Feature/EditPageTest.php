<?php

use App\Booking\AvailabilityService;
use App\Filament\Esnaf\Pages\EditPage;
use App\Models\TenantProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

use function Pest\Livewire\livewire;

function pageForm(array $override = []): array
{
    return $override + [
        'headline' => 'Moda, Kadıköy', 'bio' => 'Usta eller.', 'address' => null, 'map_url' => null, 'whatsapp_phone' => null,
        'socials' => ['instagram' => null, 'tiktok' => null, 'youtube' => null, 'facebook' => null, 'website' => null],
        'links' => [], 'testimonials' => [],
        'booking_min_notice_minutes' => 60, 'booking_max_advance_days' => 60, 'booking_slot_step_minutes' => 15,
        'booking_attempts_per_hour' => 5, 'booking_max_open_per_phone' => 3,
    ];
}

beforeEach(function () {
    [$this->tenant, $this->staff, $this->offer] = bookingFixture(['slug' => 'aysediyet', 'name' => 'Dyt. Ayşe']);
    actAsEsnafFor($this->tenant);
    TenantProfile::create(['headline' => 'Dyt. Ayşe']);
});

it('saves the bio and links and shows them on the public page', function () {
    livewire(EditPage::class)
        ->fillForm(pageForm(['bio' => 'Kilo yönetimi.', 'links' => [['label' => 'Tarifler', 'url' => 'https://example.com/tarif']]]))
        ->call('save')->assertHasNoFormErrors();

    $this->get(tenantUrl('aysediyet'))->assertSee('Kilo yönetimi.')->assertSee('Tarifler')->assertSee('https://example.com/tarif');
});

it('refuses links that are not http(s)', function () {
    livewire(EditPage::class)
        ->fillForm(pageForm(['links' => [['label' => 'Kötü', 'url' => 'javascript:alert(1)']]]))
        ->call('save')->assertHasFormErrors(['links.0.url']);
});

it('escapes markup typed into the bio', function () {
    livewire(EditPage::class)->fillForm(pageForm(['bio' => '<script>alert(1)</script>']))->call('save')->assertHasNoFormErrors();

    $this->get(tenantUrl('aysediyet'))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
});

it('normalises the WhatsApp number and rejects junk', function () {
    livewire(EditPage::class)->fillForm(pageForm(['whatsapp_phone' => '0532 123 45 67']))->call('save')->assertHasNoFormErrors();
    expect(TenantProfile::sole()->whatsapp_phone)->toBe('+905321234567');

    livewire(EditPage::class)->fillForm(pageForm(['whatsapp_phone' => '123']))->call('save')->assertHasFormErrors(['whatsapp_phone']);
});

it('only allows the listed slot steps', function () {
    livewire(EditPage::class)->fillForm(pageForm(['booking_slot_step_minutes' => 7]))->call('save')
        ->assertHasFormErrors(['booking_slot_step_minutes']);
});

it('applies booking settings to availability', function () {
    Carbon::setTestNow('2027-01-04 06:00:00'); // Monday 09:00 Istanbul

    livewire(EditPage::class)->fillForm(pageForm(['booking_min_notice_minutes' => 180]))->call('save')->assertHasNoFormErrors();

    $first = app(AvailabilityService::class)->slots($this->offer->fresh(), CarbonImmutable::parse('2027-01-04', 'Europe/Istanbul'))[0];
    expect($first->start->setTimezone('Europe/Istanbul')->format('H:i'))->toBe('12:00');
    Carbon::setTestNow();
});

it('saves the booking abuse limits per tenant', function () {
    livewire(EditPage::class)->fillForm(pageForm(['booking_attempts_per_hour' => 12, 'booking_max_open_per_phone' => 1]))
        ->call('save')->assertHasNoFormErrors();

    expect($this->tenant->fresh())
        ->booking_attempts_per_hour->toBe(12)
        ->booking_max_open_per_phone->toBe(1);
});

it('keeps the booking abuse limits within sane bounds', function () {
    livewire(EditPage::class)->fillForm(pageForm(['booking_attempts_per_hour' => 0, 'booking_max_open_per_phone' => 21]))
        ->call('save')->assertHasFormErrors(['booking_attempts_per_hour', 'booking_max_open_per_phone']);
});

it('saves the page language', function () {
    livewire(EditPage::class)->fillForm(pageForm(['locale' => 'en']))->call('save')->assertHasNoFormErrors();

    expect($this->tenant->fresh()->locale)->toBe('en');
});

it('rejects an unsupported page language', function () {
    livewire(EditPage::class)->fillForm(pageForm(['locale' => 'xx']))->call('save')->assertHasFormErrors(['locale']);

    expect($this->tenant->fresh()->locale)->toBe('tr');
});
