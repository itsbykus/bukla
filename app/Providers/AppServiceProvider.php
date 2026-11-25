<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Assistant\AssistantModel;
use App\Assistant\ClaudeAssistantModel;
use App\Assistant\FakeAssistantModel;
use App\Auth\CaseInsensitiveUserProvider;
use App\Auth\Impersonation;
use App\Customers\Otp\ArrayOtpSender;
use App\Customers\Otp\LogOtpSender;
use App\Customers\Otp\OtpSender;
use App\Customers\Otp\WhatsAppOtpSender;
use App\Customers\PhoneVerification;
use App\Domains\DnsResolver;
use App\Domains\SystemDnsResolver;
use App\Google\FakeGoogleCalendar;
use App\Google\GoogleCalendar;
use App\Google\HttpGoogleCalendar;
use App\Invoicing\FakeInvoiceProvider;
use App\Invoicing\InvoiceProvider;
use App\Invoicing\ParasutProvider;
use App\Payments\Fake\FakeGateway;
use App\Payments\Iyzico\IyzicoGateway;
use App\Payments\Iyzico\IyzicoSubscriptions;
use App\Payments\PaymentGateway;
use App\Payments\PaymentGateways;
use App\Payments\SubscriptionGateway;
use App\Tenancy\CurrentTenant;
use App\WhatsApp\CloudApiGateway;
use App\WhatsApp\FakeWhatsApp;
use App\WhatsApp\WhatsAppGateway;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Minishlink\WebPush\WebPush;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CurrentTenant::class);
        $this->app->bind(DnsResolver::class, SystemDnsResolver::class);
        $this->app->singleton(PaymentGateways::class);
        $this->app->singleton(GoogleCalendar::class, fn () => match (config('services.google.driver')) {
            'google' => new HttpGoogleCalendar,
            'fake' => app()->isProduction()
                ? throw new InvalidArgumentException('GOOGLE_DRIVER=fake is not allowed in production.')
                : new FakeGoogleCalendar,
            default => throw new InvalidArgumentException('Unknown GOOGLE_DRIVER: '.config('services.google.driver')),
        });
        $this->app->singleton(InvoiceProvider::class, fn () => match (config('invoicing.driver')) {
            'parasut' => new ParasutProvider,
            'fake' => app()->isProduction()
                ? throw new InvalidArgumentException('INVOICING_DRIVER=fake is not allowed in production.')
                : new FakeInvoiceProvider,
            default => throw new InvalidArgumentException('Unknown INVOICING_DRIVER: '.config('invoicing.driver')),
        });
        $this->app->singleton(AssistantModel::class, fn () => match (config('assistant.driver')) {
            'claude' => new ClaudeAssistantModel(new AnthropicClient(apiKey: (string) config('services.anthropic.key'), requestOptions: ['timeout' => 20, 'maxRetries' => 1])),
            'fake' => app()->isProduction()
                ? throw new InvalidArgumentException('ASSISTANT_DRIVER=fake is not allowed in production.')
                : new FakeAssistantModel,
            default => throw new InvalidArgumentException('Unknown ASSISTANT_DRIVER: '.config('assistant.driver')),
        });
        $this->app->bind(WebPush::class, fn () => new WebPush(['VAPID' => [
            'subject' => config('services.webpush.subject'),
            'publicKey' => config('services.webpush.public_key'),
            'privateKey' => config('services.webpush.private_key'),
        ]], client: new GuzzleClient(['allow_redirects' => false, 'timeout' => 10])));

        // One provider instance serves marketplace payments and platform billing (plan Task 2).
        // Fails closed: an unknown driver, or the fake one in production, is refused (review I1).
        $this->app->singleton(PaymentGateway::class, fn () => match (self::paymentDriver()) {
            'iyzico' => IyzicoGateway::fromConfig(),
            'fake' => new FakeGateway,
        });
        $this->app->singleton(SubscriptionGateway::class, fn ($app) => match (self::paymentDriver()) {
            'iyzico' => IyzicoSubscriptions::fromConfig(),
            'fake' => $app->make(PaymentGateway::class),
        });

        $this->app->singleton(OtpSender::class, fn () => match (self::otpDriver()) {
            'log' => new LogOtpSender,
            'array' => new ArrayOtpSender,
            'whatsapp' => app(WhatsAppOtpSender::class),
        });
        $this->app->singleton(PhoneVerification::class);

        // Same fail-closed rule as payments: the fake driver never runs in production.
        $this->app->singleton(WhatsAppGateway::class, fn () => match (config('whatsapp.driver')) {
            'cloud' => CloudApiGateway::fromConfig(),
            'fake' => app()->isProduction()
                ? throw new InvalidArgumentException('WHATSAPP_DRIVER=fake is not allowed in production.')
                : new FakeWhatsApp,
            default => throw new InvalidArgumentException('Unknown WHATSAPP_DRIVER: '.config('whatsapp.driver')),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->isolateTenantContextPerJob();

        Auth::provider('eloquent-ci', fn ($app, array $config) => new CaseInsensitiveUserProvider($app['hash'], $config['model']));

        // "Gözünden görüntüleme" (Faz 8): every record changed while a superadmin views a panel is logged.
        Event::listen(['eloquent.created: *', 'eloquent.updated: *', 'eloquent.deleted: *'], Impersonation::recordChange(...));
        Event::listen(Login::class, Impersonation::forgetOnLogin(...));

        // "25 Kasım Çarşamba" / "Wednesday 25 November": the pattern follows the date's own locale (lang/*/formats.php).
        foreach ([Carbon::class, CarbonImmutable::class] as $class) {
            $class::macro('localFormat', function (string $kind): string {
                /** @var CarbonInterface $this */
                return $this->translatedFormat(__("formats.{$kind}", [], $this->locale));
            });
        }
    }

    private static function paymentDriver(): string
    {
        $driver = config('payments.driver');

        return match (true) {
            $driver === 'iyzico' => 'iyzico',
            $driver === 'fake' && ! app()->isProduction() => 'fake',
            $driver === 'fake' => throw new InvalidArgumentException('PAYMENT_DRIVER=fake is not allowed in production.'),
            default => throw new InvalidArgumentException("Unknown PAYMENT_DRIVER: {$driver}"),
        };
    }

    /** Same rule as payments: only the whatsapp driver runs in production; log and array never do. */
    private static function otpDriver(): string
    {
        $driver = config('bukla.otp.driver');

        return match (true) {
            $driver === 'whatsapp' => 'whatsapp',
            ! in_array($driver, ['log', 'array'], true) => throw new InvalidArgumentException("Unknown OTP_DRIVER: {$driver}"),
            app()->isProduction() => throw new InvalidArgumentException("OTP_DRIVER={$driver} is not allowed in production."),
            default => $driver,
        };
    }

    /**
     * A job never inherits the tenant of whoever dispatched it or of the previous job;
     * it must call CurrentTenant::run() itself.
     */
    private function isolateTenantContextPerJob(): void
    {
        Event::listen(JobProcessing::class, fn () => app(CurrentTenant::class)->suspend());
        Event::listen([JobProcessed::class, JobExceptionOccurred::class], fn () => app(CurrentTenant::class)->resume());
        Event::listen(Looping::class, fn () => app(CurrentTenant::class)->reset());
        // A rollback also rewinds set_config(); put RLS back in line with the PHP side (Faz 1 M2).
        Event::listen(TransactionRolledBack::class, fn () => app(CurrentTenant::class)->resync());
    }
}
