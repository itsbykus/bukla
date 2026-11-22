<?php

use App\Enums\OrderStatus;
use App\Enums\PayoutProfileStatus;
use App\Enums\PayoutStatus;
use App\Enums\SubMerchantType;
use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Faz 3 payments: payout profiles (iyzico sub-merchants), orders, refunds; hold + deposit columns. */
return new class extends Migration
{
    private const TABLES = ['payout_profiles', 'orders', 'refunds'];

    public function up(): void
    {
        Schema::table('offers', fn (Blueprint $table) => $table->unsignedSmallInteger('deposit_bps')->nullable()->after('deposit_minor'));
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_deposit_rule CHECK (
            payment_mode <> 'deposit' OR (
                (deposit_minor IS NOT NULL) <> (deposit_bps IS NOT NULL)
                AND (deposit_minor IS NULL OR deposit_minor < price_minor)
                AND (deposit_bps IS NULL OR deposit_bps BETWEEN 100 AND 9900)
            ))");

        Schema::table('appointments', function (Blueprint $table) {
            $table->timestampTz('hold_expires_at')->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_hold CHECK ((status = 'pending_payment') = (hold_expires_at IS NOT NULL))");

        Schema::create('payout_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('type');
            $table->string('contact_name');
            $table->string('contact_surname');
            $table->string('email');
            $table->string('gsm_number', 20);
            $table->string('address', 500);
            // Encrypted casts (KVKK / spec §13): ciphertext is longer than the plain value.
            $table->text('iban')->nullable();
            $table->text('identity_number')->nullable();
            $table->text('tax_number')->nullable();
            $table->string('tax_office')->nullable();
            $table->string('legal_company_title')->nullable();
            $table->string('provider_key')->nullable();
            $table->string('status')->default(PayoutProfileStatus::Draft->value);
            $table->string('rejection_reason', 500)->nullable();
            $table->timestampTz('registered_at')->nullable();
            $table->timestamps();
        });
        $this->checkIn('payout_profiles', 'type', SubMerchantType::class);
        $this->checkIn('payout_profiles', 'status', PayoutProfileStatus::class);

        Schema::create('orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('offer_id');
            $table->unsignedBigInteger('appointment_id')->nullable()->unique();
            $table->unsignedBigInteger('customer_id');
            $table->string('status')->default(OrderStatus::Pending->value);
            $table->unsignedInteger('amount_minor');
            $table->unsignedInteger('total_minor');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('commission_bps');
            $table->unsignedInteger('commission_minor');
            $table->unsignedInteger('to_tenant_minor');
            $table->unsignedInteger('provider_fee_minor')->nullable();
            $table->unsignedInteger('refunded_minor')->default(0);
            $table->string('provider');
            $table->string('provider_token')->nullable()->unique();
            $table->string('provider_payment_id')->nullable();
            $table->string('provider_transaction_id')->nullable();
            $table->string('payout_status')->default(PayoutStatus::None->value);
            $table->timestampTz('payout_approved_at')->nullable();
            $table->string('consent_version');
            $table->text('consent_text');
            $table->timestampTz('consented_at');
            $table->string('consent_ip', 45);
            $table->timestampTz('paid_at')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
            $table->foreign(['tenant_id', 'offer_id'])->references(['tenant_id', 'id'])->on('offers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'appointment_id'])->references(['tenant_id', 'id'])->on('appointments')->restrictOnDelete();
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
        });
        $this->checkIn('orders', 'status', OrderStatus::class);
        $this->checkIn('orders', 'payout_status', PayoutStatus::class);
        DB::statement('ALTER TABLE orders ADD CONSTRAINT orders_amounts CHECK (
            amount_minor > 0 AND amount_minor <= total_minor
            AND commission_minor + to_tenant_minor = amount_minor
            AND refunded_minor <= amount_minor)');

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->char('order_id', 26);
            $table->unsignedInteger('amount_minor');
            $table->unsignedInteger('commission_minor');
            $table->string('reason');
            $table->string('provider_reference')->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->restrictOnDelete();
        });

        foreach (self::TABLES as $table) {
            Rls::enable($table);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
        DB::statement('ALTER TABLE appointments DROP CONSTRAINT IF EXISTS appointments_hold');
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
            $table->dropColumn(['hold_expires_at', 'cancellation_reason']);
        });
        DB::statement('ALTER TABLE offers DROP CONSTRAINT IF EXISTS offers_deposit_rule');
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn('deposit_bps'));
    }

    /** @param  class-string<BackedEnum>  $enum */
    private function checkIn(string $table, string $column, string $enum): void
    {
        $values = implode(',', array_map(fn ($c) => "'{$c->value}'", $enum::cases()));
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_values CHECK ({$column} IN ({$values}))");
    }
};
