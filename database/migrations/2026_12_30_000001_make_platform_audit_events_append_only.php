<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * P6-05: the operator audit log is append-only in the database, not only in the model.
 * UPDATE and DELETE on a row are refused by a trigger, so a query that bypasses Eloquent, a bug or a
 * careless console session cannot rewrite history. (TRUNCATE and dropping the table remain superuser acts.)
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('central')->unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION platform_audit_events_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'platform_audit_events is append-only (% refused)', TG_OP;
            END;
            $$ LANGUAGE plpgsql;

            DROP TRIGGER IF EXISTS platform_audit_events_append_only ON platform_audit_events;
            CREATE TRIGGER platform_audit_events_append_only
                BEFORE UPDATE OR DELETE ON platform_audit_events
                FOR EACH ROW EXECUTE FUNCTION platform_audit_events_append_only();
        SQL);
    }

    public function down(): void
    {
        DB::connection('central')->unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS platform_audit_events_append_only ON platform_audit_events;
            DROP FUNCTION IF EXISTS platform_audit_events_append_only();
        SQL);
    }
};
