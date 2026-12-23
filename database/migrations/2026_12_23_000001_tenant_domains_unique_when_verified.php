<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Security review (2026-12-23): a name was unique even before it was proven, so anyone could hold a
 * domain they do not own. Now only a verified name is unique; failed_checks counts the daily
 * re-checks that no longer find the TXT record (VerifyDomain).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_domains', function (Blueprint $table) {
            $table->dropUnique(['domain']);
            $table->unsignedSmallInteger('failed_checks')->default(0);
        });
        DB::statement('create unique index tenant_domains_verified_domain_unique on tenant_domains (domain) where verified_at is not null');
    }

    public function down(): void
    {
        DB::statement('drop index tenant_domains_verified_domain_unique');
        Schema::table('tenant_domains', function (Blueprint $table) {
            $table->dropColumn('failed_checks');
            $table->unique('domain');
        });
    }
};
