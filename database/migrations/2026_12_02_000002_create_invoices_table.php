<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Faz 10 e-arşiv: one invoice per paid order, remembering each step's id at the provider. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->ulid('order_id');
            $table->string('status')->default('pending');
            $table->string('contact_ref')->nullable();
            $table->string('sales_invoice_ref')->nullable();
            $table->string('job_ref')->nullable();
            $table->string('document_ref')->nullable();
            $table->string('document_number')->nullable();
            $table->string('error', 500)->nullable();
            $table->unsignedSmallInteger('polls')->default(0);
            $table->timestampTz('issued_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'order_id']);
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE invoices ADD CONSTRAINT invoices_status_values CHECK (status IN ('pending','issuing','issued','failed'))");
        Rls::enable('invoices');
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
