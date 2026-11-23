<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Faz 7: a tenant's own domain (Standart and Profesyonel), proven by a DNS TXT record. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('domain', 253)->unique();
            $table->char('token', 32);
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestamps();
        });
        Rls::enable('tenant_domains');
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_domains');
    }
};
