<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Faz 10 PayTR final review: at most one own account takes new orders per tenant, even with two saves at once. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX tenant_payment_accounts_one_active ON tenant_payment_accounts (tenant_id) WHERE removed_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX tenant_payment_accounts_one_active');
    }
};
