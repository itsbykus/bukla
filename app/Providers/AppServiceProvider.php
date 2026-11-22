<?php

namespace App\Providers;

use App\Auth\CaseInsensitiveUserProvider;
use App\Payments\Fake\FakeGateway;
use App\Payments\Iyzico\IyzicoGateway;
use App\Payments\Iyzico\IyzicoSubscriptions;
use App\Payments\PaymentGateway;
use App\Payments\SubscriptionGateway;
use App\Tenancy\CurrentTenant;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CurrentTenant::class);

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
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->isolateTenantContextPerJob();

        Auth::provider('eloquent-ci', fn ($app, array $config) => new CaseInsensitiveUserProvider($app['hash'], $config['model']));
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

    /**
     * A job never inherits the tenant of whoever dispatched it or of the previous job;
     * it must call CurrentTenant::run() itself.
     */
    private function isolateTenantContextPerJob(): void
    {
        Event::listen(JobProcessing::class, fn () => app(CurrentTenant::class)->suspend());
        Event::listen([JobProcessed::class, JobExceptionOccurred::class], fn () => app(CurrentTenant::class)->resume());
        Event::listen(Looping::class, fn () => app(CurrentTenant::class)->reset());
    }
}
