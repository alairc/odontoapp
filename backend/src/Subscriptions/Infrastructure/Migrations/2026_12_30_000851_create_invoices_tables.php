<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The invoices of the accounts (RN-ASS-050 to RN-ASS-057), with
 * tenant_isolation (rule 8).
 *
 * - One invoice for each cycle of a subscription, by a unique key (RN-ASS-056);
 * - plan, price and the fiscal data of the clinic (billed_to) are a copy of the
 *   day of the issue (RN-ASS-028, RN-ASS-051);
 * - nothing is deleted: a payment reversed keeps its row (RN-ASS-054);
 * - the number is one sequence of the platform, not a fiscal document.
 *
 * The backoffice role writes, and the routine runs on it. The application reads
 * what the clinic may see (RN-ASS-057, RN-ASS-062), without the reasons typed by
 * the operator. The instructions of payment are one text of the platform
 * (RN-ASS-052), so their table has no clinic_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SEQUENCE subscriptions.invoice_numbers');
        DB::statement('REVOKE ALL ON SEQUENCE subscriptions.invoice_numbers FROM PUBLIC');
        DB::statement('GRANT USAGE ON SEQUENCE subscriptions.invoice_numbers TO odonto_backoffice');

        Schema::create('subscriptions.invoices', function (Blueprint $table): void {
            $table->uuid('invoice_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('subscription_id');
            $table->bigInteger('number');
            $table->uuid('plan_id');
            $table->text('plan_name');
            $table->integer('plan_version');
            $table->date('period_starts_on');
            $table->date('period_ends_on');
            $table->bigInteger('price_cents');
            $table->bigInteger('discount_cents');
            $table->text('discount_reason')->nullable();
            $table->date('issued_on');
            $table->date('due_on');
            $table->jsonb('billed_to');
            $table->text('status');
            $table->date('cancelled_on')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->text('fiscal_note_number')->nullable();
            $table->date('fiscal_note_issued_on')->nullable();
            $table->uuid('fiscal_note_pdf_id')->nullable();
            $table->uuid('fiscal_note_xml_id')->nullable();
            $table->integer('version');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique('number', 'invoices_number_unique');
            $table->unique(['subscription_id', 'period_starts_on'], 'invoices_cycle_unique');
            $table->index(['clinic_id', 'due_on'], 'invoices_clinic_index');
            $table->index(['status', 'due_on'], 'invoices_status_index');
            $table->foreign('subscription_id')->references('subscription_id')->on('subscriptions.subscriptions');
            $table->foreign(['plan_id', 'plan_version'])->references(['plan_id', 'number'])->on('subscriptions.plan_versions');
        });

        // Goes away with the table, migrate:fresh included.
        DB::statement('ALTER SEQUENCE subscriptions.invoice_numbers OWNED BY subscriptions.invoices.number');

        DB::statement("ALTER TABLE subscriptions.invoices ADD CONSTRAINT invoices_status_check CHECK (status IN ('open', 'paid', 'cancelled'))");
        DB::statement('ALTER TABLE subscriptions.invoices ADD CONSTRAINT invoices_amount_check CHECK (price_cents > 0 AND discount_cents >= 0 AND discount_cents < price_cents)');
        DB::statement('ALTER TABLE subscriptions.invoices ADD CONSTRAINT invoices_discount_check CHECK ((discount_cents > 0) = (discount_reason IS NOT NULL))');
        DB::statement('ALTER TABLE subscriptions.invoices ADD CONSTRAINT invoices_dates_check CHECK (period_ends_on > period_starts_on AND due_on > issued_on)');
        DB::statement("ALTER TABLE subscriptions.invoices ADD CONSTRAINT invoices_cancelled_check CHECK ((status = 'cancelled') = (cancelled_on IS NOT NULL) AND (cancelled_on IS NULL) = (cancellation_reason IS NULL))");
        DB::statement('ALTER TABLE subscriptions.invoices ADD CONSTRAINT invoices_note_check CHECK (
            (fiscal_note_number IS NULL) = (fiscal_note_issued_on IS NULL)
            AND (fiscal_note_number IS NOT NULL OR (fiscal_note_pdf_id IS NULL AND fiscal_note_xml_id IS NULL)))');
        DB::statement("ALTER TABLE subscriptions.invoices ADD CONSTRAINT invoices_billed_to_check CHECK (jsonb_typeof(billed_to) = 'object')");

        Schema::create('subscriptions.invoice_payments', function (Blueprint $table): void {
            $table->uuid('payment_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('invoice_id');
            $table->date('paid_on');
            $table->text('method');
            $table->bigInteger('amount_cents');
            $table->text('note')->nullable();
            $table->date('recorded_on');
            $table->timestampTz('recorded_at', 6);
            $table->timestampTz('reversed_at', 6)->nullable();
            $table->text('reversal_reason')->nullable();
            $table->foreign('invoice_id')->references('invoice_id')->on('subscriptions.invoices');
        });

        DB::statement("ALTER TABLE subscriptions.invoice_payments ADD CONSTRAINT invoice_payments_method_check CHECK (method IN ('pix', 'bank_transfer', 'boleto', 'card', 'cash', 'other'))");
        DB::statement('ALTER TABLE subscriptions.invoice_payments ADD CONSTRAINT invoice_payments_amount_check CHECK (amount_cents > 0)');
        DB::statement('ALTER TABLE subscriptions.invoice_payments ADD CONSTRAINT invoice_payments_reversal_check CHECK ((reversed_at IS NULL) = (reversal_reason IS NULL))');
        // One payment in force for each invoice: there is no partial payment (RN-ASS-053).
        DB::statement('CREATE UNIQUE INDEX invoice_payments_in_force_unique ON subscriptions.invoice_payments (invoice_id) WHERE reversed_at IS NULL');

        DB::statement('ALTER TABLE subscriptions.invoices ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE subscriptions.invoices FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON subscriptions.invoices
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('CREATE POLICY owner_lookup ON subscriptions.invoices FOR SELECT TO CURRENT_USER USING (true)');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON subscriptions.invoices TO odonto_backoffice');

        DB::statement('ALTER TABLE subscriptions.invoice_payments ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE subscriptions.invoice_payments FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON subscriptions.invoice_payments
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('CREATE POLICY owner_lookup ON subscriptions.invoice_payments FOR SELECT TO CURRENT_USER USING (true)');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON subscriptions.invoice_payments TO odonto_backoffice');

        DB::statement('GRANT SELECT (invoice_id, clinic_id, number, plan_name, period_starts_on, period_ends_on, price_cents, discount_cents, issued_on, due_on, status,
            fiscal_note_number, fiscal_note_issued_on, fiscal_note_pdf_id, fiscal_note_xml_id) ON subscriptions.invoices TO odonto_app');
        DB::statement('GRANT SELECT (invoice_id, clinic_id, paid_on, reversed_at) ON subscriptions.invoice_payments TO odonto_app');

        DB::statement('CREATE OR REPLACE VIEW subscriptions.backoffice_invoices WITH (security_barrier) AS
            SELECT i.*, p.paid_on, p.method AS payment_method, p.amount_cents AS paid_cents, p.note AS payment_note
              FROM subscriptions.invoices i
              LEFT JOIN subscriptions.invoice_payments p ON p.invoice_id = i.invoice_id AND p.reversed_at IS NULL');
        DB::statement('REVOKE ALL ON subscriptions.backoffice_invoices FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.backoffice_invoices TO odonto_backoffice');

        Schema::create('subscriptions.payment_instructions', function (Blueprint $table): void {
            $table->boolean('singleton')->primary();
            $table->text('instructions');
            $table->timestampTz('updated_at', 6);
        });
        DB::statement('ALTER TABLE subscriptions.payment_instructions ADD CONSTRAINT payment_instructions_singleton_check CHECK (singleton)');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON subscriptions.payment_instructions TO odonto_backoffice');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS subscriptions.backoffice_invoices');
        Schema::dropIfExists('subscriptions.payment_instructions');
        Schema::dropIfExists('subscriptions.invoice_payments');
        Schema::dropIfExists('subscriptions.invoices');
    }
};
