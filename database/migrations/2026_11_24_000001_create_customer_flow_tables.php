<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 4 customer flow: session packages and digital files as offers, the customer's package
 * balance, package use and reschedule count on appointments, the tenant's cancellation rules.
 */
return new class extends Migration
{
    private const TABLES = ['package_services', 'customer_packages'];

    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->unsignedSmallInteger('session_count')->nullable();
            $table->unsignedSmallInteger('validity_days')->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
        });
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_type_fields CHECK (
            (type <> 'service' OR duration_minutes IS NOT NULL)
            AND (type <> 'package' OR (session_count IS NOT NULL AND validity_days IS NOT NULL
                AND session_count BETWEEN 1 AND 100 AND validity_days BETWEEN 1 AND 730 AND payment_mode = 'full'))
            AND (type <> 'digital' OR (file_path IS NOT NULL AND file_name IS NOT NULL AND payment_mode = 'full'))
        )");

        Schema::create('package_services', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('package_id');
            $table->unsignedBigInteger('service_id');
            $table->unique(['tenant_id', 'package_id', 'service_id']);
            $table->foreign(['tenant_id', 'package_id'])->references(['tenant_id', 'id'])->on('offers')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'service_id'])->references(['tenant_id', 'id'])->on('offers')->cascadeOnDelete();
        });

        Schema::create('customer_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('offer_id');
            $table->char('order_id', 26)->unique();
            $table->unsignedSmallInteger('sessions_total');
            $table->unsignedSmallInteger('sessions_used')->default(0);
            $table->timestampTz('expires_at');
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'customer_id']);
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'offer_id'])->references(['tenant_id', 'id'])->on('offers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE customer_packages ADD CONSTRAINT customer_packages_sessions CHECK (sessions_used BETWEEN 0 AND sessions_total)'); // both NOT NULL

        Schema::table('appointments', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_package_id')->nullable();
            $table->unsignedSmallInteger('reschedule_count')->default(0);
            $table->foreign(['tenant_id', 'customer_package_id'])->references(['tenant_id', 'id'])->on('customer_packages')->restrictOnDelete();
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedSmallInteger('cancel_notice_hours')->default(24);
            $table->unsignedSmallInteger('reschedule_max')->default(1);
        });

        foreach (self::TABLES as $table) {
            Rls::enable($table);
        }
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn(['cancel_notice_hours', 'reschedule_max']));
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'customer_package_id']);
            $table->dropColumn(['customer_package_id', 'reschedule_count']);
        });
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
        DB::statement('ALTER TABLE offers DROP CONSTRAINT IF EXISTS offers_type_fields');
        Schema::table('offers', fn (Blueprint $table) => $table->dropColumn(['session_count', 'validity_days', 'file_path', 'file_name']));
    }
};
