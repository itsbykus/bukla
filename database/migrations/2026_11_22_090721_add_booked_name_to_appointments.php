<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The name typed at booking time. Until phone numbers are verified (OTP, Faz 4) a booking
 * must not rewrite the shared customer record, so what was typed is kept here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', fn (Blueprint $table) => $table->string('booked_name')->nullable()->after('customer_id'));
    }

    public function down(): void
    {
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn('booked_name'));
    }
};
