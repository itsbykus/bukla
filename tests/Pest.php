<?php

use App\Tenancy\CurrentTenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->afterEach(function () {
        if (app()->bound(CurrentTenant::class)) {
            app(CurrentTenant::class)->clear();
        }
    })
    ->in('Feature');
