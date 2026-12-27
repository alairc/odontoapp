<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The accounts of the approved plans (PRD-006 §3, TP-2), with
 * tenant_isolation (rule 8): one per plan, its installments and their
 * payments. Plan, patient and users live in other modules: ids only, no
 * foreign key (rule 1). Nothing is deleted: a payment is reversed, never
 * removed (RN-FIN-014); updates come with TP-3.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receivables.plan_accounts', function (Blueprint $table): void {
            $table->uuid('plan_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('patient_id');
            $table->text('plan_number');
            $table->uuid('responsible_id');
            $table->bigInteger('total_cents');
            $table->date('approved_on');
            $table->uuid('approved_by');
            $table->timestampTz('opened_at');
            $table->integer('version');
            $table->index(['clinic_id', 'patient_id'], 'plan_accounts_patient_index');
        });

        DB::statement('ALTER TABLE receivables.plan_accounts ADD CONSTRAINT plan_accounts_total_check CHECK (total_cents >= 0)');

        Schema::create('receivables.installments', function (Blueprint $table): void {
            $table->uuid('installment_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('plan_id');
            $table->integer('number');
            $table->bigInteger('amount_cents');
            $table->date('due_date');
            $table->text('payment_method');
            $table->boolean('invoice_issued');
            $table->foreign('plan_id')->references('plan_id')->on('receivables.plan_accounts');
            $table->unique(['plan_id', 'number'], 'installments_number_unique');
            $table->index(['clinic_id', 'due_date'], 'installments_due_index');
        });

        DB::statement('ALTER TABLE receivables.installments ADD CONSTRAINT installments_number_check CHECK (number BETWEEN 1 AND 24)');
        DB::statement('ALTER TABLE receivables.installments ADD CONSTRAINT installments_amount_check CHECK (amount_cents >= 0)');
        DB::statement("ALTER TABLE receivables.installments ADD CONSTRAINT installments_method_check CHECK (payment_method IN ('cash', 'credit_card', 'debit_card', 'pix', 'transfer', 'boleto', 'check'))");

        Schema::create('receivables.payments', function (Blueprint $table): void {
            $table->uuid('payment_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('installment_id');
            $table->bigInteger('amount_cents');
            $table->date('paid_on');
            $table->text('payment_method');
            $table->uuid('recorded_by');
            $table->timestampTz('recorded_at');
            $table->foreign('installment_id')->references('installment_id')->on('receivables.installments');
            $table->index('installment_id', 'payments_installment_index');
        });

        DB::statement('ALTER TABLE receivables.payments ADD CONSTRAINT payments_amount_check CHECK (amount_cents > 0)');
        DB::statement("ALTER TABLE receivables.payments ADD CONSTRAINT payments_method_check CHECK (payment_method IN ('cash', 'credit_card', 'debit_card', 'pix', 'transfer', 'boleto', 'check'))");

        DB::statement('ALTER TABLE receivables.plan_accounts ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE receivables.plan_accounts FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON receivables.plan_accounts
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('ALTER TABLE receivables.installments ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE receivables.installments FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON receivables.installments
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('ALTER TABLE receivables.payments ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE receivables.payments FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON receivables.payments
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT ON receivables.plan_accounts TO odonto_app');
        DB::statement('GRANT SELECT, INSERT ON receivables.installments TO odonto_app');
        DB::statement('GRANT SELECT, INSERT ON receivables.payments TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('receivables.payments');
        Schema::dropIfExists('receivables.installments');
        Schema::dropIfExists('receivables.plan_accounts');
    }
};
