<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Abuse limits for the public booking sheet, set by each tenant (Sayfam → Randevu ayarları). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedSmallInteger('booking_attempts_per_hour')->default(5);
            $table->unsignedSmallInteger('booking_max_open_per_phone')->default(3);
        });

        DB::statement('ALTER TABLE tenants ADD CONSTRAINT tenants_booking_attempts_per_hour_range CHECK (booking_attempts_per_hour BETWEEN 1 AND 50)');
        DB::statement('ALTER TABLE tenants ADD CONSTRAINT tenants_booking_max_open_per_phone_range CHECK (booking_max_open_per_phone BETWEEN 1 AND 20)');
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn(['booking_attempts_per_hour', 'booking_max_open_per_phone']));
    }
};
