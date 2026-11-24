<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** KVKK data subject requests (spec §14): a customer asks the tenant (the data controller) to erase their data. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->string('type');
            $table->string('status')->default('open');
            $table->string('reject_reason', 500)->nullable();
            $table->timestampTz('requested_at');
            $table->timestampTz('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE data_requests ADD CONSTRAINT data_requests_type_values CHECK (type IN ('erase'))");
        DB::statement("ALTER TABLE data_requests ADD CONSTRAINT data_requests_status_values CHECK (status IN ('open', 'done', 'rejected'))");
        // One open request per customer: pressing the button twice asks once.
        DB::statement("CREATE UNIQUE INDEX data_requests_one_open ON data_requests (tenant_id, customer_id) WHERE status = 'open'");

        Rls::enable('data_requests');
    }

    public function down(): void
    {
        Schema::dropIfExists('data_requests');
    }
};
