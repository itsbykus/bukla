<?php

use Illuminate\Routing\Route;

/*
 * Spec §13: every write endpoint of ours is rate limited. Left out: Filament (its own login,
 * sign-up and reset limits), Livewire's update endpoint (component actions limit themselves:
 * OTP, booking attempts, KVKK actions) and Laravel's signed local-disk upload URL.
 */
it('throttles every write route outside Filament and Livewire', function () {
    $missing = collect(app('router')->getRoutes()->getRoutes())
        ->reject(fn (Route $route) => array_diff($route->methods(), ['GET', 'HEAD']) === [])
        ->reject(fn (Route $route) => str_starts_with((string) $route->getName(), 'filament.') || str_starts_with((string) $route->getName(), 'storage.')
            || str_starts_with($route->uri(), 'livewire'))
        ->reject(fn (Route $route) => collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'throttle:')))
        ->map(fn (Route $route) => implode('|', $route->methods()).' '.$route->uri())
        ->values()->all();

    expect($missing)->toBe([], 'Not rate limited: '.implode(', ', $missing));
});
