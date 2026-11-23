<?php

use App\Enums\PayoutStatus;
use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 7: a Profesyonel tenant's own iyzico account (keys encrypted by the model). An order remembers
 * which account it was opened with; "direct" orders never go through a payout.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_payment_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('provider');
            $table->text('api_key');
            $table->text('secret_key');
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('removed_at')->nullable(); // kept: earlier orders are refunded with these keys
            $table->timestamps();
        });
        Rls::enable('tenant_payment_accounts');

        Schema::table('orders', fn (Blueprint $table) => $table->string('provider_account')->default('platform'));
        DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_provider_account_values CHECK (provider_account IN ('platform','own'))");
        self::payoutValues(array_map(fn (PayoutStatus $s) => $s->value, PayoutStatus::cases()));
    }

    public function down(): void
    {
        self::payoutValues(['none', 'held', 'approved', 'refunded']);
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_provider_account_values');
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('provider_account'));
        Schema::dropIfExists('tenant_payment_accounts');
    }

    /** @param list<string> $values */
    private static function payoutValues(array $values): void
    {
        DB::statement('ALTER TABLE orders DROP CONSTRAINT orders_payout_status_values');
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_payout_status_values CHECK (payout_status IN ('.implode(',', array_map(fn ($v) => "'{$v}'", $values)).'))');
    }
};
