<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The life of an approved plan (TP-4): the units of each item done, with
 * date and Professional, kept when undone (RN-PLA-014); items cancelled by
 * closing the treatment or by an amendment (RN-PLA-027, RN-PLA-033); the
 * conclusion and the cancellation with their reason; and, on cancellation,
 * what was refunded and what was retained (RN-PLA-040, RN-PLA-041).
 *
 * Items of an approved plan are no longer rewritten: they are updated in
 * place, so the position becomes a deferred unique key. The new table has
 * tenant_isolation (rule 8); the professional lives in IdentityAccess: id
 * only, no foreign key (rule 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE treatment.plans
            ADD COLUMN closure_reason text NULL,
            ADD COLUMN refund_cents bigint NULL,
            ADD COLUMN refund_on date NULL,
            ADD COLUMN refund_method text NULL,
            ADD COLUMN retained_cents bigint NULL,
            ADD COLUMN retention_reason text NULL');

        DB::statement('ALTER TABLE treatment.plans DROP CONSTRAINT plans_status_check');
        DB::statement("ALTER TABLE treatment.plans ADD CONSTRAINT plans_status_check CHECK (status IN ('draft', 'refused', 'discarded', 'approved', 'concluded', 'cancelled'))");
        DB::statement("ALTER TABLE treatment.plans ADD CONSTRAINT plans_closure_check CHECK (
            (closure_reason IS NULL OR (status IN ('concluded', 'cancelled') AND char_length(closure_reason) BETWEEN 1 AND 500))
            AND (status <> 'cancelled' OR closure_reason IS NOT NULL)
        )");
        DB::statement("ALTER TABLE treatment.plans ADD CONSTRAINT plans_refund_check CHECK (
            (refund_cents IS NULL AND refund_on IS NULL AND refund_method IS NULL AND retained_cents IS NULL AND retention_reason IS NULL)
            OR (status = 'cancelled' AND refund_cents >= 0 AND retained_cents >= 0
                AND ((refund_cents = 0 AND refund_on IS NULL AND refund_method IS NULL)
                    OR (refund_cents > 0 AND refund_on IS NOT NULL AND refund_method IN ('cash', 'credit_card', 'debit_card', 'pix', 'transfer', 'boleto', 'check')))
                AND ((retained_cents = 0 AND retention_reason IS NULL)
                    OR (retained_cents > 0 AND char_length(retention_reason) BETWEEN 1 AND 500)))
        )");

        DB::statement('ALTER TABLE treatment.plan_items
            ADD COLUMN cancelled_by uuid NULL,
            ADD COLUMN cancelled_at timestamptz NULL,
            ADD COLUMN cancellation_keeps_value boolean NULL');
        DB::statement('ALTER TABLE treatment.plan_items ADD CONSTRAINT plan_items_cancellation_check CHECK (
            (cancelled_by IS NULL AND cancelled_at IS NULL AND cancellation_keeps_value IS NULL)
            OR (cancelled_by IS NOT NULL AND cancelled_at IS NOT NULL AND cancellation_keeps_value IS NOT NULL)
        )');
        DB::statement('ALTER TABLE treatment.plan_items DROP CONSTRAINT plan_items_position_unique');
        DB::statement('ALTER TABLE treatment.plan_items ADD CONSTRAINT plan_items_position_unique UNIQUE (plan_id, position) DEFERRABLE INITIALLY DEFERRED');

        DB::statement('CREATE TABLE treatment.plan_item_executions (
            execution_id uuid PRIMARY KEY,
            position integer NOT NULL,
            clinic_id uuid NOT NULL,
            plan_id uuid NOT NULL REFERENCES treatment.plans (plan_id),
            item_id uuid NOT NULL REFERENCES treatment.plan_items (item_id),
            performed_on date NOT NULL,
            professional_id uuid NOT NULL,
            recorded_by uuid NOT NULL,
            recorded_at timestamptz NOT NULL,
            undone_by uuid NULL,
            undone_at timestamptz NULL,
            CONSTRAINT plan_item_executions_undone_check CHECK ((undone_by IS NULL) = (undone_at IS NULL)),
            CONSTRAINT plan_item_executions_position_unique UNIQUE (plan_id, position)
        )');
        DB::statement('CREATE INDEX plan_item_executions_plan_index ON treatment.plan_item_executions (clinic_id, plan_id)');

        DB::statement('ALTER TABLE treatment.plan_item_executions ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE treatment.plan_item_executions FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON treatment.plan_item_executions
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT UPDATE ON treatment.plan_items TO odonto_app');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON treatment.plan_item_executions TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE treatment.plan_item_executions');
        DB::statement('REVOKE UPDATE ON treatment.plan_items FROM odonto_app');
        DB::statement('ALTER TABLE treatment.plan_items DROP CONSTRAINT plan_items_position_unique');
        DB::statement('ALTER TABLE treatment.plan_items ADD CONSTRAINT plan_items_position_unique UNIQUE (plan_id, position)');
        DB::statement('ALTER TABLE treatment.plan_items DROP CONSTRAINT plan_items_cancellation_check, DROP COLUMN cancelled_by, DROP COLUMN cancelled_at, DROP COLUMN cancellation_keeps_value');
        DB::statement('ALTER TABLE treatment.plans DROP CONSTRAINT plans_refund_check, DROP CONSTRAINT plans_closure_check, DROP CONSTRAINT plans_status_check');
        DB::statement("ALTER TABLE treatment.plans ADD CONSTRAINT plans_status_check CHECK (status IN ('draft', 'refused', 'discarded', 'approved'))");
        DB::statement('ALTER TABLE treatment.plans DROP COLUMN closure_reason, DROP COLUMN refund_cents, DROP COLUMN refund_on, DROP COLUMN refund_method, DROP COLUMN retained_cents, DROP COLUMN retention_reason');
    }
};
