<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-owned booking data. Every table: tenant_id + forced RLS (see RlsCoverageTest).
 */
return new class extends Migration
{
    private const TABLES = [
        'staff_members', 'working_hours', 'time_offs', 'offers', 'offer_staff_member',
        'customers', 'appointments', 'tenant_profiles',
    ];

    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedInteger('booking_min_notice_minutes')->default(60);
            $table->unsignedSmallInteger('booking_max_advance_days')->default(60);
            $table->unsignedSmallInteger('booking_slot_step_minutes')->default(15);
        });

        $tenantId = fn (Blueprint $table) => $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();

        Schema::create('staff_members', function (Blueprint $table) use ($tenantId) {
            $table->id();
            $tenantId($table);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('working_hours', function (Blueprint $table) use ($tenantId) {
            $table->id();
            $tenantId($table);
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // ISO 1 = Monday … 7 = Sunday
            $table->time('starts_at');
            $table->time('ends_at');
            $table->index(['staff_member_id', 'weekday']);
        });
        DB::statement('ALTER TABLE working_hours ADD CONSTRAINT working_hours_order CHECK (ends_at > starts_at)');
        DB::statement('ALTER TABLE working_hours ADD CONSTRAINT working_hours_weekday CHECK (weekday BETWEEN 1 AND 7)');

        Schema::create('time_offs', function (Blueprint $table) use ($tenantId) {
            $table->id();
            $tenantId($table);
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->index(['staff_member_id', 'starts_at']);
        });
        DB::statement('ALTER TABLE time_offs ADD CONSTRAINT time_offs_order CHECK (ends_at > starts_at)');

        Schema::create('offers', function (Blueprint $table) use ($tenantId) {
            $table->id();
            $tenantId($table);
            $table->string('type');
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('price_minor');
            $table->unsignedInteger('compare_at_price_minor')->nullable();
            $table->char('currency', 3);
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->string('location_mode')->nullable();
            $table->string('payment_mode')->default('unpaid');
            $table->unsignedInteger('deposit_minor')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['tenant_id', 'is_active', 'sort']);
        });

        Schema::create('offer_staff_member', function (Blueprint $table) use ($tenantId) {
            $tenantId($table);
            $table->foreignId('offer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_member_id')->constrained()->cascadeOnDelete();
            $table->primary(['offer_id', 'staff_member_id']);
        });

        Schema::create('customers', function (Blueprint $table) use ($tenantId) {
            $table->id();
            $tenantId($table);
            $table->string('name');
            $table->string('phone', 20); // E.164
            $table->string('email')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'phone']);
        });

        Schema::create('appointments', function (Blueprint $table) use ($tenantId) {
            $table->id();
            $tenantId($table);
            $table->foreignId('staff_member_id')->constrained()->restrictOnDelete();
            $table->foreignId('offer_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->timestampTz('blocked_until'); // ends_at + buffer
            $table->string('status');
            $table->string('location');
            $table->unsignedInteger('price_minor');
            $table->char('currency', 3);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'starts_at']);
        });
        DB::statement('ALTER TABLE appointments ADD CONSTRAINT appointments_order CHECK (ends_at > starts_at AND blocked_until >= ends_at)');
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement("ALTER TABLE appointments ADD CONSTRAINT appointments_no_overlap
            EXCLUDE USING gist (staff_member_id WITH =, tstzrange(starts_at, blocked_until, '[)') WITH &&)
            WHERE (status <> 'cancelled')");

        Schema::create('tenant_profiles', function (Blueprint $table) {
            $table->foreignUlid('tenant_id')->primary()->constrained('tenants')->cascadeOnDelete();
            $table->string('headline')->nullable();
            $table->text('bio')->nullable();
            $table->string('avatar_path')->nullable();
            $table->string('cover_path')->nullable();
            $table->char('theme_color', 7)->default('#3b4cca');
            $table->string('address')->nullable();
            $table->string('map_url')->nullable();
            $table->string('whatsapp_phone', 20)->nullable();
            $table->json('socials')->nullable();
            $table->json('links')->nullable();
            $table->json('testimonials')->nullable();
            $table->timestamps();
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

        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn([
            'booking_min_notice_minutes', 'booking_max_advance_days', 'booking_slot_step_minutes',
        ]));
    }
};
