<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The account after the plan changes (TP-4). A cancelled plan cancels the
 * installments not settled and keeps the paid ones, with the day, who
 * cancelled and how what was paid split between refund and retention
 * (RN-PLA-040, RN-PLA-041). An amendment may add an installment after the
 * 24 of the approval (RN-PLA-033), so the number only has to be positive.
 * The policies tenant_isolation already cover the new columns (rule 8).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE receivables.plan_accounts
            ADD COLUMN cancelled_on date NULL,
            ADD COLUMN cancelled_by uuid NULL,
            ADD COLUMN refund_cents bigint NULL,
            ADD COLUMN retained_cents bigint NULL');
        DB::statement('ALTER TABLE receivables.plan_accounts ADD CONSTRAINT plan_accounts_cancellation_check CHECK (
            (cancelled_on IS NULL AND cancelled_by IS NULL AND refund_cents IS NULL AND retained_cents IS NULL)
            OR (cancelled_on IS NOT NULL AND cancelled_by IS NOT NULL AND refund_cents >= 0 AND retained_cents >= 0)
        )');

        DB::statement('ALTER TABLE receivables.installments ADD COLUMN cancelled boolean NOT NULL DEFAULT false');
        DB::statement('ALTER TABLE receivables.installments DROP CONSTRAINT installments_number_check');
        DB::statement('ALTER TABLE receivables.installments ADD CONSTRAINT installments_number_check CHECK (number >= 1)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE receivables.installments DROP CONSTRAINT installments_number_check');
        DB::statement('ALTER TABLE receivables.installments ADD CONSTRAINT installments_number_check CHECK (number BETWEEN 1 AND 24)');
        DB::statement('ALTER TABLE receivables.installments DROP COLUMN cancelled');
        DB::statement('ALTER TABLE receivables.plan_accounts DROP CONSTRAINT plan_accounts_cancellation_check, DROP COLUMN cancelled_on, DROP COLUMN cancelled_by, DROP COLUMN refund_cents, DROP COLUMN retained_cents');
    }
};
