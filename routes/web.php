<?php

use App\Auth\Impersonation;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use App\Http\Controllers\DigitalDownloadController;
use App\Http\Controllers\GoogleOAuthController;
use App\Http\Controllers\InvoicePdfController;
use App\Http\Controllers\IyzicoWebhookController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\ParasutOAuthController;
use App\Http\Controllers\PaymentLinkController;
use App\Http\Controllers\PaymentReturnController;
use App\Http\Controllers\PaytrCallbackController;
use App\Http\Controllers\PaytrReturnController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\SubscriptionReturnController;
use App\Http\Controllers\TlsAskController;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Http\Middleware\ResolveCustomDomain;
use App\Http\Middleware\ResolvePublicTenant;
use App\Tenancy\SlugGenerator;
use Illuminate\Support\Facades\Route;

/*
 * A tenant's own domain (Faz 7). Registered first: routes without a domain match every host.
 * The pattern leaves out our own names (app and site domains with subdomains, the app host);
 * a name with a letter TLD is required, so IPs and "localhost" never land here.
 */
$own = array_filter([config('bukla.app_domain'), config('bukla.site_domain'), parse_url((string) config('app.url'), PHP_URL_HOST)]);
$ownPattern = implode('|', array_map(fn ($d) => preg_quote($d, '/'), $own));
Route::domain('{customHost}')
    ->where(['customHost' => "(?!(?:[a-z0-9-]+\.)*(?:{$ownPattern})$)(?:[a-z0-9-]+\.)+[a-z][a-z0-9-]*"])
    ->middleware(ResolveCustomDomain::class)
    ->group(function () {
        Route::get('/', [PublicPageController::class, 'bio'])->name('public.custom.bio');
        Route::get('/magaza', [PublicPageController::class, 'store'])->name('public.custom.store');
        Route::get('/randevularim', [PublicPageController::class, 'myBookings'])->name('public.custom.my');
        Route::get('/kvkk', [PublicPageController::class, 'privacy'])->name('public.custom.kvkk');
    });

// Caddy on-demand TLS asks here before issuing a certificate (Faz 7).
Route::get('/internal/tls-izni', TlsAskController::class)->name('tls.ask');

Route::get('/', function () {
    return view('welcome');
});

// The platform's legal texts (Faz 8). "yasal" is a reserved slug.
Route::get('/yasal/{key}', LegalPageController::class)->name('legal.show');

Route::get('/manifest.webmanifest', ManifestController::class)->name('manifest');

// Panel push notifications (Faz 6): the service worker lives at the root so it may control the whole site.
Route::get('/sw.js', fn () => response(file_get_contents(resource_path('js/sw.js')), 200, [
    'Content-Type' => 'application/javascript; charset=UTF-8', 'Service-Worker-Allowed' => '/', 'Cache-Control' => 'no-cache',
]))->name('sw');
Route::middleware(['auth', 'throttle:30,1'])->group(function () {
    // Google Calendar consent (Faz 7): the signed-in user's own account for their own staff calendar.
    Route::get('/panel/google/baglan', [GoogleOAuthController::class, 'connect'])->name('google.connect');
    Route::get('/panel/google/donus', [GoogleOAuthController::class, 'callback'])->name('google.callback');
    // Paraşüt for e-arşiv invoices (Faz 10): the owner's own company.
    Route::get('/panel/parasut/baglan', [ParasutOAuthController::class, 'connect'])->name('parasut.connect');
    Route::get('/panel/parasut/donus', [ParasutOAuthController::class, 'callback'])->name('parasut.callback');
    Route::get('/panel/fatura/{invoice}', InvoicePdfController::class)->whereNumber('invoice')->name('invoice.pdf');
    Route::post('/panel/push', [PushSubscriptionController::class, 'store'])->name('push.store');
    Route::delete('/panel/push', [PushSubscriptionController::class, 'destroy'])->name('push.destroy');
    // A superadmin leaves "esnafın gözünden görüntüleme" (Faz 8); the admin session stays.
    Route::post('/panel/gozunden-cik', function () {
        Impersonation::stop();

        return redirect(TenantResource::getUrl('index', panel: 'admin'));
    })->name('impersonation.stop');
});

// iyzico posts the customer's browser back here after the payment form (Faz 3).
Route::post('/odeme/donus', PaymentReturnController::class)->middleware('throttle:60,1')->name('payment.return');
Route::get('/odeme/paytr/{order}/{result}', PaytrReturnController::class)->whereIn('result', ['ok', 'fail'])->middleware(['signed', 'throttle:60,1'])->name('payment.paytr.return');
Route::post('/abonelik/donus', SubscriptionReturnController::class)->middleware('throttle:60,1')->name('subscription.return');
Route::post('/webhooks/iyzico', IyzicoWebhookController::class)->middleware('throttle:60,1')->name('webhooks.iyzico');
Route::post('/webhooks/paytr', PaytrCallbackController::class)->middleware('throttle:120,1')->name('webhooks.paytr');

// Meta's WhatsApp webhook (Faz 5): GET checks the subscription, POST carries signed events.
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->middleware('throttle:60,1');
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])->middleware('throttle:120,1')->name('webhooks.whatsapp');

// Bought digital files: signed, time-limited links (Faz 4).
Route::get('/indir/{order}', DigitalDownloadController::class)->middleware(['signed', 'throttle:30,1'])->name('digital.download');

// Brand component preview (docs/brand). Local development only.
Route::get('/_bukla', function () {
    abort_unless(app()->isLocal(), 404);

    return view('bukla-preview');
})->name('bukla.preview');

/*
 * Public tenant pages. The slug pattern itself excludes reserved words (admin, panel, livewire…),
 * so these routes can never shadow our own, whatever the registration order. Uppercase is allowed
 * here only so ResolvePublicTenant can 301 it to lowercase.
 */
$reserved = implode('|', array_map(fn ($w) => preg_quote($w, '/'), SlugGenerator::RESERVED));
$slugPattern = "(?!(?i:{$reserved})(?:/|$))[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*";

Route::domain('{slug}.'.config('bukla.app_domain'))
    ->middleware(ResolvePublicTenant::class)
    ->where(['slug' => $slugPattern])
    ->group(function () {
        Route::get('/', [PublicPageController::class, 'bio'])->name('public.sub.bio');
        Route::get('/magaza', [PublicPageController::class, 'store'])->name('public.sub.store');
        Route::get('/randevularim', [PublicPageController::class, 'myBookings'])->name('public.sub.my');
        Route::get('/kvkk', [PublicPageController::class, 'privacy'])->name('public.sub.kvkk');
    });

Route::middleware(ResolvePublicTenant::class)
    ->where(['slug' => $slugPattern])
    ->group(function () {
        Route::get('/{slug}', [PublicPageController::class, 'bio'])->name('public.bio');
        Route::get('/{slug}/magaza', [PublicPageController::class, 'store'])->name('public.store');
        Route::get('/{slug}/randevularim', [PublicPageController::class, 'myBookings'])->name('public.my');
        Route::get('/{slug}/kvkk', [PublicPageController::class, 'privacy'])->name('public.kvkk');
        Route::get('/{slug}/ode/{offer}', PaymentLinkController::class)->whereNumber('offer')->middleware(['signed', 'throttle:30,1'])->name('public.pay');
    });
