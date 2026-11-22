<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Foreign key checks ignore RLS. Composite keys (tenant_id, x_id) → parent(tenant_id, id)
 * make the database refuse a child row that points at another tenant's parent row.
 * Rule for every future tenant table: reference tenant-owned parents this way.
 */
return new class extends Migration
{
    /** child table => [column => [parent table, on delete]] */
    private const LINKS = [
        'working_hours' => ['staff_member_id' => ['staff_members', 'cascade']],
        'time_offs' => ['staff_member_id' => ['staff_members', 'cascade']],
        'offer_staff_member' => [
            'offer_id' => ['offers', 'cascade'],
            'staff_member_id' => ['staff_members', 'cascade'],
        ],
        'appointments' => [
            'staff_member_id' => ['staff_members', 'restrict'],
            'offer_id' => ['offers', 'restrict'],
            'customer_id' => ['customers', 'restrict'],
        ],
    ];

    public function up(): void
    {
        foreach (['staff_members', 'offers', 'customers'] as $parent) {
            Schema::table($parent, fn (Blueprint $table) => $table->unique(['tenant_id', 'id']));
        }

        foreach (self::LINKS as $child => $columns) {
            Schema::table($child, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column => [$parent, $onDelete]) {
                    $table->dropForeign([$column]);
                    $table->foreign(['tenant_id', $column])
                        ->references(['tenant_id', 'id'])->on($parent)
                        ->onDelete($onDelete);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::LINKS as $child => $columns) {
            Schema::table($child, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column => [$parent, $onDelete]) {
                    $table->dropForeign(['tenant_id', $column]);
                    $table->foreign($column)->references('id')->on($parent)->onDelete($onDelete);
                }
            });
        }

        foreach (['staff_members', 'offers', 'customers'] as $parent) {
            Schema::table($parent, fn (Blueprint $table) => $table->dropUnique(['tenant_id', 'id']));
        }
    }
};
