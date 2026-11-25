<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 10 AI WhatsApp booking: one conversation per customer phone on the tenant's own number, and its
 * messages (bodies encrypted by the model: a client may write health details, as in notes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_connections', fn (Blueprint $table) => $table->boolean('ai_enabled')->default(false));

        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('phone', 20);
            $table->timestampTz('paused_until')->nullable();
            $table->timestampTz('last_inbound_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'phone']);
            $table->unique(['tenant_id', 'id']);
        });
        Rls::enable('ai_conversations');

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('ai_conversation_id');
            $table->string('wa_message_id')->nullable();
            $table->string('role', 10);
            $table->text('body');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['tenant_id', 'wa_message_id']);
            $table->foreign(['tenant_id', 'ai_conversation_id'])->references(['tenant_id', 'id'])->on('ai_conversations')->cascadeOnDelete();
            $table->index(['ai_conversation_id', 'created_at']);
        });
        DB::statement("ALTER TABLE ai_messages ADD CONSTRAINT ai_messages_role_values CHECK (role IN ('customer','assistant'))");
        Rls::enable('ai_messages');
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
        Schema::table('whatsapp_connections', fn (Blueprint $table) => $table->dropColumn('ai_enabled'));
    }
};
