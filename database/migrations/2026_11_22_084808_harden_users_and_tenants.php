<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One account per e-mail regardless of case (Ayse@… vs ayse@…).
        DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email))');

        // A tenant always points at an existing plan.
        Schema::table('tenants', function (Blueprint $table) {
            $table->foreign('plan_code')->references('code')->on('plans')->cascadeOnUpdate()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropForeign(['plan_code']));
        DB::statement('DROP INDEX IF EXISTS users_email_lower_unique');
    }
};
