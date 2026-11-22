<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plan staff limit enforced by the database (the panel pre-check alone is check-then-act).
 * Locking the tenant row serialises concurrent activations for the same tenant, and the
 * trigger covers every write path. Error message: staff_limit_reached (mapped to a form error).
 * Idempotent (CREATE OR REPLACE): migrate:fresh drops tables but not functions.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION enforce_staff_limit() RETURNS trigger AS $$
            DECLARE
                lim integer;
                active_count integer;
            BEGIN
                IF NOT NEW.is_active OR (TG_OP = 'UPDATE' AND OLD.is_active) THEN
                    RETURN NEW;
                END IF;

                SELECT p.staff_limit INTO lim
                FROM tenants t JOIN plans p ON p.code = t.plan_code
                WHERE t.id = NEW.tenant_id
                FOR UPDATE OF t;

                IF lim IS NULL THEN
                    RETURN NEW;
                END IF;

                SELECT count(*) INTO active_count
                FROM staff_members
                WHERE tenant_id = NEW.tenant_id AND is_active AND id <> NEW.id;

                IF active_count >= lim THEN
                    RAISE EXCEPTION 'staff_limit_reached' USING ERRCODE = 'P0001';
                END IF;

                RETURN NEW;
            END
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS staff_members_enforce_limit ON staff_members;
            CREATE TRIGGER staff_members_enforce_limit
                BEFORE INSERT OR UPDATE OF is_active ON staff_members
                FOR EACH ROW EXECUTE FUNCTION enforce_staff_limit();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS staff_members_enforce_limit ON staff_members; DROP FUNCTION IF EXISTS enforce_staff_limit();');
    }
};
