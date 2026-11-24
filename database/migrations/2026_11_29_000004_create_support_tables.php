<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** "Destek talepleri" (spec §12): a tenant user writes to the platform, the superadmin answers. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 120);
            $table->string('status')->default('open');
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_status_values CHECK (status IN ('open', 'answered', 'closed'))");

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('support_ticket_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('from_platform')->default(false);
            $table->text('body');
            $table->timestamps();
            $table->index(['tenant_id', 'support_ticket_id']);
            $table->foreign(['tenant_id', 'support_ticket_id'])->references(['tenant_id', 'id'])->on('support_tickets')->cascadeOnDelete();
        });

        Rls::enable('support_tickets');
        Rls::enable('support_messages');
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
    }
};
