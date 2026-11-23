<?php

use App\Tenancy\Rls;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 6 esnaf panel: encrypted customer notes, packages granted by hand, the ledger (ön muhasebe),
 * the setup wizard flag, push subscriptions and Laravel's notifications table.
 */
return new class extends Migration
{
    private const TABLES = ['customer_notes', 'ledger_entries'];

    public function up(): void
    {
        Schema::create('customer_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body'); // encrypted by the model
            $table->timestamps();
            $table->index(['tenant_id', 'customer_id']);
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
        });

        // A package can be granted by hand (paid outside the platform): no order then.
        Schema::table('customer_packages', function (Blueprint $table) {
            $table->char('order_id', 26)->nullable()->change();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->date('occurred_on');
            $table->string('type');
            $table->string('category');
            $table->bigInteger('amount_minor');
            $table->string('description')->nullable();
            $table->char('order_id', 26)->nullable();
            $table->unsignedBigInteger('refund_id')->nullable(); // refunds has no (tenant_id, id) key; kept as a plain reference
            $table->string('source');
            $table->timestamps();
            $table->index(['tenant_id', 'occurred_on']);
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_values CHECK (
            type IN ('income','expense') AND source IN ('auto','manual') AND (source = 'auto' OR amount_minor > 0))");
        // One automatic entry per order, refund and type, whatever retries happen.
        DB::statement("CREATE UNIQUE INDEX ledger_entries_auto_once ON ledger_entries (tenant_id, order_id, COALESCE(refund_id, 0), type) WHERE source = 'auto'");

        Schema::table('tenants', fn (Blueprint $table) => $table->timestampTz('setup_completed_at')->nullable());
        DB::table('tenants')->update(['setup_completed_at' => now()]); // only new sign-ups go through the wizard

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('endpoint', 1000)->unique();
            $table->string('public_key');
            $table->string('auth_token');
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        foreach (self::TABLES as $table) {
            Rls::enable($table);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('push_subscriptions');
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('setup_completed_at'));
        Schema::dropIfExists('ledger_entries');
        Schema::table('customer_packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('granted_by');
        });
        Schema::dropIfExists('customer_notes');
    }
};
