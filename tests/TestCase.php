<?php

namespace Tests;

use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Plans are reference data every tenant needs (tenants.plan_code FK); seeded once per test run. */
    protected bool $seed = true;

    protected string $seeder = PlanSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        // Tests never depend on a fresh `npm run build`.
        $this->withoutVite();
    }
}
