<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * theme_color was a free hex (pre-brand plan). The brand book allows only the fixed list in
 * docs/brand/tokens.json (color.tenantThemes), so it now holds a list id; null = Bukla colour.
 */
return new class extends Migration
{
    public function up(): void
    {
        // NOT NULL goes first: existing rows are set to NULL by the type change.
        DB::statement('ALTER TABLE tenant_profiles ALTER COLUMN theme_color DROP DEFAULT');
        DB::statement('ALTER TABLE tenant_profiles ALTER COLUMN theme_color DROP NOT NULL');
        DB::statement('ALTER TABLE tenant_profiles ALTER COLUMN theme_color TYPE varchar(20) USING NULL');
    }

    public function down(): void
    {
        DB::statement("UPDATE tenant_profiles SET theme_color = '#3b4cca'");
        DB::statement('ALTER TABLE tenant_profiles ALTER COLUMN theme_color TYPE char(7)');
        DB::statement("ALTER TABLE tenant_profiles ALTER COLUMN theme_color SET DEFAULT '#3b4cca'");
        DB::statement('ALTER TABLE tenant_profiles ALTER COLUMN theme_color SET NOT NULL');
    }
};
