<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 10 e-arşiv: a tenant's connection to its own Paraşüt company (tokens encrypted by the model) and
 * one invoice per paid order, remembering each step's id so a retry picks up where it stopped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('provider');
            $table->string('company_id')->nullable();
            $table->string('company_name')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestampTz('token_expires_at')->nullable();
            $table->smallInteger('vat_rate')->default(20);
            $table->boolean('auto_issue')->default(true);
            $table->string('status')->default('connected');
            $table->string('last_error')->nullable();
            $table->timestampTz('connected_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("ALTER TABLE invoice_connections ADD CONSTRAINT invoice_connections_values CHECK (provider IN ('parasut') AND status IN ('connected','disconnected') AND vat_rate IN (0,1,10,20))");
        Rls::enable('invoice_connections');
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_connections');
    }
};
