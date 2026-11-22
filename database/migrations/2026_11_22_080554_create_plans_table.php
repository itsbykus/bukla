<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Global (no RLS). Prices in minor units, commission in basis points (800 = 8%).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->string('code')->primary();
            $table->json('name');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->unsignedInteger('monthly_price_minor');
            $table->unsignedInteger('yearly_price_minor');
            $table->char('currency', 3)->default('TRY');
            $table->unsignedSmallInteger('commission_bps');
            $table->unsignedSmallInteger('own_provider_commission_bps')->nullable();
            $table->unsignedInteger('staff_limit')->nullable();
            $table->unsignedInteger('platform_whatsapp_monthly_limit')->nullable();
            $table->json('features');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
