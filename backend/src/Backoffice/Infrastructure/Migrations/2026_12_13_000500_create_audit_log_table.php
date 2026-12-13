<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Audit of the backoffice (RN-BKO-010, ADR-0016 §8): operator (or command), IP,
 * action, affected account, reason and time. Append only:
 *
 * - odonto_backoffice has only SELECT and INSERT;
 * - a trigger refuses UPDATE and DELETE from anyone, the owner included.
 *
 * The affected account is "affected_clinic_id", not "clinic_id": this is a
 * table of the platform, read across accounts by the backoffice, not a table
 * of an account under tenant_isolation (rule 8).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backoffice.audit_log', function (Blueprint $table): void {
            $table->uuid('entry_id')->primary();
            $table->text('action');
            $table->text('actor');
            $table->uuid('operator_id')->nullable();
            $table->ipAddress('ip')->nullable();
            $table->uuid('affected_clinic_id')->nullable();
            $table->text('reason')->nullable();
            $table->jsonb('metadata');
            $table->timestampTz('occurred_at', 6);
            $table->foreign('operator_id')->references('operator_id')->on('backoffice.operators');
            $table->index(['affected_clinic_id', 'occurred_at'], 'audit_log_clinic_index');
            $table->index(['operator_id', 'occurred_at'], 'audit_log_operator_index');
        });

        DB::statement("ALTER TABLE backoffice.audit_log ADD CONSTRAINT audit_log_action_check CHECK (action ~ '^backoffice\\.[a-z][a-z0-9_]*$')");
        DB::statement("ALTER TABLE backoffice.audit_log ADD CONSTRAINT audit_log_actor_check CHECK (actor IN ('operator', 'command'))");
        DB::statement("ALTER TABLE backoffice.audit_log ADD CONSTRAINT audit_log_metadata_check CHECK (jsonb_typeof(metadata) = 'object')");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION backoffice.refuse_audit_change() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'backoffice.audit_log is append only (RN-BKO-010)'
                    USING ERRCODE = 'insufficient_privilege';
            END
            $$
            SQL);
        DB::statement('CREATE TRIGGER audit_log_append_only BEFORE UPDATE OR DELETE ON backoffice.audit_log FOR EACH ROW EXECUTE FUNCTION backoffice.refuse_audit_change()');

        DB::statement('GRANT SELECT, INSERT ON backoffice.audit_log TO odonto_backoffice');
    }

    public function down(): void
    {
        Schema::dropIfExists('backoffice.audit_log');
        DB::statement('DROP FUNCTION IF EXISTS backoffice.refuse_audit_change()');
    }
};
