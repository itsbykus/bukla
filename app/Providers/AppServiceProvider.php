<?php

namespace App\Providers;

use App\Auth\CaseInsensitiveUserProvider;
use App\Tenancy\CurrentTenant;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CurrentTenant::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->isolateTenantContextPerJob();

        Auth::provider('eloquent-ci', fn ($app, array $config) => new CaseInsensitiveUserProvider($app['hash'], $config['model']));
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
