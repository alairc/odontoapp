<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * What the list of accounts filters on without reading another schema
 * (RN-FIN-023, TP-3b, rule 1): the plan's price table, from the approval, and
 * whether the patient was removed (RN-PAC-030), from patients.patient_removed.v1.
 * The accounts open only with TP-2, not integrated before this, so the table
 * is still empty everywhere and the column can be NOT NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE receivables.plan_accounts ADD COLUMN price_table_id uuid NOT NULL');
        DB::statement('ALTER TABLE receivables.plan_accounts ADD COLUMN patient_removed boolean NOT NULL DEFAULT false');
        DB::statement('CREATE INDEX plan_accounts_list_index ON receivables.plan_accounts (clinic_id, approved_on DESC, plan_number DESC)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX receivables.plan_accounts_list_index');
        DB::statement('ALTER TABLE receivables.plan_accounts DROP COLUMN patient_removed, DROP COLUMN price_table_id');
    }
};
