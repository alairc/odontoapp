<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The approval of a budget (RN-PLA-021, TP-2): who approved and when, the
 * payment terms and the discount frozen on approval (RN-PLA-012). The
 * installments live in the receivables schema. The policy tenant_isolation of
 * treatment.plans already covers the new columns (rule 8).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE treatment.plans
            ADD COLUMN approved_by uuid NULL,
            ADD COLUMN approved_at timestamptz NULL,
            ADD COLUMN payment_method text NULL,
            ADD COLUMN installments_count integer NULL,
            ADD COLUMN down_payment boolean NULL,
            ADD COLUMN frozen_discount_cents bigint NULL');

        DB::statement('ALTER TABLE treatment.plans DROP CONSTRAINT plans_status_check');
        DB::statement("ALTER TABLE treatment.plans ADD CONSTRAINT plans_status_check CHECK (status IN ('draft', 'refused', 'discarded', 'approved'))");
        DB::statement("ALTER TABLE treatment.plans ADD CONSTRAINT plans_approval_check CHECK (
            (approved_by IS NULL AND approved_at IS NULL AND payment_method IS NULL AND installments_count IS NULL AND down_payment IS NULL AND frozen_discount_cents IS NULL AND status <> 'approved')
            OR (approved_by IS NOT NULL AND approved_at IS NOT NULL AND payment_method IS NOT NULL AND installments_count IS NOT NULL AND down_payment IS NOT NULL AND frozen_discount_cents IS NOT NULL AND status NOT IN ('draft', 'refused', 'discarded'))
        )");
        DB::statement("ALTER TABLE treatment.plans ADD CONSTRAINT plans_payment_method_check CHECK (payment_method IS NULL OR payment_method IN ('cash', 'credit_card', 'debit_card', 'pix', 'transfer', 'boleto', 'check'))");
        DB::statement('ALTER TABLE treatment.plans ADD CONSTRAINT plans_installments_count_check CHECK (installments_count IS NULL OR installments_count BETWEEN 1 AND 24)');
        DB::statement('ALTER TABLE treatment.plans ADD CONSTRAINT plans_frozen_discount_check CHECK (frozen_discount_cents IS NULL OR frozen_discount_cents >= 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE treatment.plans DROP CONSTRAINT plans_frozen_discount_check, DROP CONSTRAINT plans_installments_count_check, DROP CONSTRAINT plans_payment_method_check, DROP CONSTRAINT plans_approval_check, DROP CONSTRAINT plans_status_check');
        DB::statement("ALTER TABLE treatment.plans ADD CONSTRAINT plans_status_check CHECK (status IN ('draft', 'refused', 'discarded'))");
        DB::statement('ALTER TABLE treatment.plans DROP COLUMN approved_by, DROP COLUMN approved_at, DROP COLUMN payment_method, DROP COLUMN installments_count, DROP COLUMN down_payment, DROP COLUMN frozen_discount_cents');
    }
};
