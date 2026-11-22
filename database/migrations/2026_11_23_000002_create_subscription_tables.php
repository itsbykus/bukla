<?php

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform billing (spec §10 "Platform abonelik ücretleri"): provider pricing plans per
 * package and period (platform table), the tenant's subscription and its renewal events.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_prices', function (Blueprint $table) {
            $table->id();
            $table->string('plan_code');
            $table->string('interval');
            $table->unsignedInteger('price_minor');
            $table->char('currency', 3);
            $table->string('provider');
            $table->string('provider_product_ref');
            $table->string('provider_plan_ref');
            $table->boolean('is_current')->default(true);
            $table->timestamps();
            $table->foreign('plan_code')->references('code')->on('plans')->restrictOnDelete();
        });
        DB::statement('CREATE UNIQUE INDEX plan_prices_one_current ON plan_prices (plan_code, interval, provider) WHERE is_current');
        $this->checkIn('plan_prices', 'interval', BillingInterval::class);

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('plan_code');
            $table->string('interval');
            $table->foreignId('plan_price_id')->constrained('plan_prices')->restrictOnDelete();
            $table->string('status');
            $table->string('provider');
            $table->string('provider_subscription_ref')->nullable()->unique();
            $table->string('provider_customer_ref')->nullable();
            $table->string('provider_token')->nullable()->unique();
            $table->timestampTz('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestampTz('past_due_since')->nullable();
            $table->string('last_failed_order_ref')->nullable();
            $table->timestampTz('last_retry_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign('plan_code')->references('code')->on('plans')->restrictOnDelete();
        });
        DB::statement("CREATE UNIQUE INDEX subscriptions_one_open ON subscriptions (tenant_id) WHERE status IN ('pending', 'active', 'past_due')");
        $this->checkIn('subscriptions', 'interval', BillingInterval::class);
        $this->checkIn('subscriptions', 'status', SubscriptionStatus::class);

        Schema::create('subscription_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('subscription_id');
            $table->string('order_ref')->unique();
            $table->string('type');
            $table->json('payload');
            $table->timestamps();
            $table->foreign(['tenant_id', 'subscription_id'])->references(['tenant_id', 'id'])->on('subscriptions')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE subscription_events ADD CONSTRAINT subscription_events_type_values CHECK (type IN ('renewed', 'failed'))");

        Rls::enable('subscriptions');
        Rls::enable('subscription_events');
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_prices');
    }

    /** @param  class-string<BackedEnum>  $enum */
    private function checkIn(string $table, string $column, string $enum): void
    {
        $values = implode(',', array_map(fn ($c) => "'{$c->value}'", $enum::cases()));
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_values CHECK ({$column} IN ({$values}))");
    }
};
