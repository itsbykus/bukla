<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Faz 5 WhatsApp: the tenant's connected number, every customer message sent, reminder times. */
return new class extends Migration
{
    private const TABLES = ['whatsapp_connections', 'customer_messages'];

    public function up(): void
    {
        Schema::create('whatsapp_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('waba_id')->unique();
            $table->string('phone_number_id');
            $table->string('display_phone')->nullable();
            $table->text('access_token')->nullable();
            $table->boolean('coexistence')->default(false);
            $table->string('status');
            $table->string('last_error')->nullable();
            $table->jsonb('templates')->default('{}');
            $table->timestampTz('connected_at')->nullable();
            $table->timestampTz('disconnected_at')->nullable();
            $table->timestamps();
        });
        DB::statement("ALTER TABLE whatsapp_connections ADD CONSTRAINT whatsapp_connections_status_values CHECK (status IN ('connected','disconnected'))");

        Schema::create('customer_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('appointment_id')->nullable();
            $table->char('order_id', 26)->nullable();
            $table->string('kind');
            $table->string('channel');
            $table->string('status');
            $table->string('provider_message_id')->nullable()->index();
            $table->string('error')->nullable();
            $table->string('dedupe_key')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'dedupe_key']);
            $table->index(['tenant_id', 'channel', 'created_at']);
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->restrictOnDelete();
            $table->foreign(['tenant_id', 'appointment_id'])->references(['tenant_id', 'id'])->on('appointments')->restrictOnDelete();
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE customer_messages ADD CONSTRAINT customer_messages_channel_values CHECK (channel IN ('tenant','platform','email','none'))");
        DB::statement("ALTER TABLE customer_messages ADD CONSTRAINT customer_messages_status_values CHECK (status IN ('queued','sent','delivered','read','failed'))");

        Schema::table('tenants', fn (Blueprint $table) => $table->jsonb('reminder_hours')->default('[24, 2]'));

        foreach (self::TABLES as $table) {
            Rls::enable($table);
        }
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('reminder_hours'));
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
        }
    }
};
