<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 10 PayTR: a tenant may have one own account per provider (iyzico, PayTR); only one takes new
 * orders. An order remembers the account it was opened with, so it is refunded with the same keys
 * after the tenant switches provider. PayTR needs a merchant number next to its key and salt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_payment_accounts', function (Blueprint $table) {
            $table->string('merchant_id')->nullable();
            $table->dropUnique(['tenant_id']);
            $table->unique(['tenant_id', 'provider']);
            $table->unique(['tenant_id', 'id']);
        });
        DB::statement("ALTER TABLE tenant_payment_accounts ADD CONSTRAINT tenant_payment_accounts_provider_values CHECK (provider IN ('iyzico','paytr'))");

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_account_id')->nullable();
            $table->foreign(['tenant_id', 'payment_account_id'])->references(['tenant_id', 'id'])->on('tenant_payment_accounts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'payment_account_id']);
            $table->dropColumn('payment_account_id');
        });
        DB::statement('ALTER TABLE tenant_payment_accounts DROP CONSTRAINT tenant_payment_accounts_provider_values');
        Schema::table('tenant_payment_accounts', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
            $table->dropUnique(['tenant_id', 'provider']);
            $table->unique(['tenant_id']);
            $table->dropColumn('merchant_id');
        });
    }
};
