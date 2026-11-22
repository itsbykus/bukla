<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('profession');
            $table->string('locale', 10)->default('tr');
            $table->char('currency', 3)->default('TRY');
            $table->string('timezone')->default('Europe/Istanbul');
            $table->char('country', 2)->default('TR');
            $table->string('plan_code')->default('baslangic');
            $table->string('status')->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
