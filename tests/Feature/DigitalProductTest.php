<?php

use App\Customers\PhoneVerification;
use App\Filament\Esnaf\Resources\Offers\Pages\CreateOffer;
use App\Livewire\BookingSheet;
use App\Mail\DigitalDelivery;
use App\Models\Offer;
use App\Models\Order;
use App\Payments\PaymentGateway;
use App\Payments\RefundOrder;
use App\Tenancy\CurrentTenant;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Storage::fake(config('bukla.digital_disk'));
    Mail::fake();
});
afterEach(fn () => Carbon::setTestNow());

/** paidFixture + a ₺250 PDF guide stored on the digital disk. @return array{0: mixed, 1: Offer} */
function digitalFixture(): array
{
    $fx = paidFixture();
    $offer = app(CurrentTenant::class)->run($fx[0], fn () => Offer::factory()->digital()->create());
    Storage::disk(config('bukla.digital_disk'))->put($offer->file_path, '%PDF-1.4 rehber');

    return [$fx[0], $offer];
}

/** Buys the file through the sheet and pays; returns the paid order. */
function buyFile($tenant, Offer $offer, string $email = ''): Order
{
    app(CurrentTenant::class)->clear();
    Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])
        ->call('openFor', $offer->id)
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->set('email', $email)->call('book')->passOtp()
        ->set('consent', true)->call('pay')->assertSet('step', 'pay');
    $order = app(CurrentTenant::class)->run($tenant, fn () => Order::sole());
    app(PaymentGateway::class)->settle($order->provider_token, paid: true);
    test()->post('/odeme/donus', ['token' => $order->provider_token]);

    return app(CurrentTenant::class)->run($tenant, fn () => $order->fresh());
}

it('stores the uploaded file on the private disk with its original name', function () {
    [$tenant] = paidFixture();
    actAsEsnafFor($tenant);

    // Livewire's fake uploads lose their name and type on Windows, so the field's storage
    // settings are checked here and a real upload is tried in the browser (Task 8).
    livewire(CreateOffer::class)->fillForm(['type' => 'digital'])
        ->assertFormFieldExists('file_path', fn (FileUpload $field) => $field->getDiskName() === config('bukla.digital_disk')
            && $field->getDiskName() !== 'public'
            && $field->getVisibility() === 'private'
            && $field->getDirectory() === "digital/{$tenant->id}"
            && $field->getFileNamesStatePath() === 'data.file_name'
            && in_array('application/pdf', $field->getAcceptedFileTypes(), true))
        ->assertFormFieldIsVisible('file_path')
        ->assertFormFieldIsHidden('duration_minutes');

    // A digital offer cannot be saved without its file.
    livewire(CreateOffer::class)->fillForm([
        'type' => 'digital', 'name' => 'Tarif Kitabı', 'price_minor' => '120', 'is_active' => true, 'payment_mode' => 'unpaid',
    ])->call('create')->assertHasFormErrors(['file_path' => 'required']);
});

it('delivers a download link after payment', function () {
    [$tenant, $offer] = digitalFixture();

    $order = buyFile($tenant, $offer, 'zeynep@example.com');
    $this->get(tenantUrl($tenant->slug, "/?odeme={$order->id}"))->assertSee(__('booking.download'))->assertSee('/indir/'.$order->id, false);
    Mail::assertQueued(DigitalDelivery::class, fn (DigitalDelivery $mail) => $mail->hasTo('zeynep@example.com') && $mail->orderId === $order->id);
});

it('sends no e-mail when the customer gave none', function () {
    [$tenant, $offer] = digitalFixture();

    buyFile($tenant, $offer);

    Mail::assertNothingQueued();
});

it('downloads the file through a signed link', function () {
    [$tenant, $offer] = digitalFixture();
    $order = buyFile($tenant, $offer);

    $response = $this->get(app(CurrentTenant::class)->run($tenant, fn () => $order->downloadUrl()));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('Beslenme Rehberi.pdf')
        ->and($response->streamedContent())->toBe('%PDF-1.4 rehber');
});

it('refuses expired, tampered and refunded download links', function () {
    [$tenant, $offer] = digitalFixture();
    $order = buyFile($tenant, $offer);
    $url = app(CurrentTenant::class)->run($tenant, fn () => $order->downloadUrl());

    $other = (string) Str::ulid();
    $this->get(str_replace($order->id, strtolower($other), $url))->assertForbidden();

    $this->travel(73)->hours();
    $this->get($url)->assertForbidden();
    $this->travelBack();

    app(CurrentTenant::class)->run($tenant, fn () => app(RefundOrder::class)->handle($order->fresh(), null, 'tenant'));
    $this->get(app(CurrentTenant::class)->run($tenant, fn () => $order->fresh()->downloadUrl()))->assertStatus(410);
});

it('never serves a file from another tenant', function () {
    [$tenant, $offer] = digitalFixture();
    $order = buyFile($tenant, $offer);
    // A link signed for an id that does not exist anywhere (e.g. from another tenant's deleted order).
    $foreign = URL::temporarySignedRoute('digital.download', now()->addHour(), ['order' => strtolower((string) Str::ulid())]);

    $this->get($foreign)->assertNotFound();
    // The signature covers the id: the real order's link only ever serves that order's file.
    $this->get(app(CurrentTenant::class)->run($tenant, fn () => $order->downloadUrl()))->assertOk();
});

it('states the waiver of withdrawal for digital content', function () {
    [$tenant, $offer] = digitalFixture();
    app(CurrentTenant::class)->clear();

    Livewire::test(BookingSheet::class, ['tenantId' => $tenant->id])
        ->call('openFor', $offer->id)
        ->set('name', 'Zeynep Kaya')->set('phone', '0532 123 45 67')->call('book')->passOtp()
        ->assertSet('step', 'consent')
        ->assertSee(__('booking.consent.accept_digital'))
        ->assertSee('m.15');
});

// Security review: an order id in a shared or leaked URL must not hand out the file.
it('shows the download link on the result page only to the verified buyer on this device', function () {
    [$tenant, $offer] = digitalFixture();
    $order = buyFile($tenant, $offer);
    app()->forgetInstance(PhoneVerification::class); // a fresh device: no verified phone

    $this->get(tenantUrl($tenant->slug, "/?odeme={$order->id}"))
        ->assertSee(__('booking.download_elsewhere'))->assertDontSee('/indir/', false);
});

// Security review: an esnaf must not point a file offer at another tenant's file.
it('keeps digital files inside the tenant\'s own folder', function () {
    [$tenant, $offer] = digitalFixture();
    $order = buyFile($tenant, $offer);
    Storage::disk(config('bukla.digital_disk'))->put('digital/other-tenant/secret.pdf', 'gizli');

    expect(fn () => app(CurrentTenant::class)->run($tenant, fn () => $offer->update(['file_path' => 'digital/other-tenant/secret.pdf'])))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(CurrentTenant::class)->run($tenant, fn () => $offer->update(['file_path' => "digital/{$tenant->id}/../other-tenant/secret.pdf"])))
        ->toThrow(InvalidArgumentException::class);

    // Even a row written around the model is not served.
    DB::table('offers')->where('id', $offer->id)->update(['file_path' => 'digital/other-tenant/secret.pdf']);
    $this->get(app(CurrentTenant::class)->run($tenant, fn () => $order->downloadUrl()))->assertNotFound();
});

it('renders the delivery e-mail with the link and my bookings', function () {
    [$tenant, $offer] = digitalFixture();
    $order = buyFile($tenant, $offer, 'zeynep@example.com');
    app(CurrentTenant::class)->clear(); // a queued mail starts without a tenant

    $html = (new DigitalDelivery($order, $tenant))->render();

    expect($html)->toContain('Beslenme Rehberi')->toContain('/indir/'.$order->id)->toContain(tenantUrl($tenant->slug, '/randevularim'));
});

// Found in the browser run: a queued job starts without a tenant, so models cannot be restored by id.
it('sends the delivery e-mail from the queue without a tenant context', function () {
    [$tenant, $offer] = digitalFixture();
    $order = buyFile($tenant, $offer, 'zeynep@example.com');
    $queued = serialize(new DigitalDelivery($order, $tenant));
    app(CurrentTenant::class)->clear();

    $html = unserialize($queued)->render();

    expect($html)->toContain('Beslenme Rehberi')->toContain('/indir/'.$order->id);
});

it('queues the file e-mail in the tenant\'s language', function () {
    [$tenant, $offer] = digitalFixture();
    $tenant->update(['locale' => 'en']);

    buyFile($tenant->fresh(), $offer, 'zeynep@example.com');

    Mail::assertQueued(DigitalDelivery::class, fn (DigitalDelivery $mail) => $mail->locale === 'en');
});
