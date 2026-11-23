<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 7 memberships: each paid month is a customer_packages row with its own start
 * (packages keep starts_at null); no session count means unlimited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_packages', function (Blueprint $table) {
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('renewal_stopped_at')->nullable();
            $table->unsignedSmallInteger('sessions_total')->nullable()->change();
        });

        DB::statement('ALTER TABLE offers DROP CONSTRAINT offers_type_fields');
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_type_fields CHECK (
            (type <> 'service' OR duration_minutes IS NOT NULL)
            AND (type <> 'package' OR (session_count IS NOT NULL AND validity_days IS NOT NULL
                AND session_count BETWEEN 1 AND 100 AND validity_days BETWEEN 1 AND 730 AND payment_mode = 'full'))
            AND (type <> 'digital' OR (file_path IS NOT NULL AND file_name IS NOT NULL AND payment_mode = 'full'))
            AND (type <> 'membership' OR (payment_mode = 'full' AND (session_count IS NULL OR session_count BETWEEN 1 AND 100)))
        )");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE offers DROP CONSTRAINT offers_type_fields');
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_type_fields CHECK (
            (type <> 'service' OR duration_minutes IS NOT NULL)
            AND (type <> 'package' OR (session_count IS NOT NULL AND validity_days IS NOT NULL
                AND session_count BETWEEN 1 AND 100 AND validity_days BETWEEN 1 AND 730 AND payment_mode = 'full'))
            AND (type <> 'digital' OR (file_path IS NOT NULL AND file_name IS NOT NULL AND payment_mode = 'full'))
        )");
        Schema::table('customer_packages', function (Blueprint $table) {
            $table->dropColumn(['starts_at', 'renewal_stopped_at']);
        });
    }
};
