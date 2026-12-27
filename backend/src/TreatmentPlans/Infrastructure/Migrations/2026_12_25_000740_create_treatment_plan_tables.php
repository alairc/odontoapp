<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The budgets of the clinic (PRD-006 §2, TP-1), with tenant_isolation
 * (rule 8): the plan, its items (replaced while it is a draft) and the last
 * number given per clinic and year (RN-PLA-006). Patient, responsible, price
 * table and procedure live in other modules: ids only, no foreign key
 * (rule 1). A plan is never deleted: a discarded one keeps its number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treatment.plans', function (Blueprint $table): void {
            $table->uuid('plan_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('patient_id');
            $table->integer('number_year');
            $table->integer('number_sequence');
            $table->uuid('responsible_id');
            $table->uuid('price_table_id');
            $table->date('plan_date');
            $table->text('notes')->nullable();
            $table->integer('validity_days');
            $table->text('discount_kind')->nullable();
            $table->bigInteger('discount_value')->nullable();
            $table->text('status');
            $table->text('refusal_reason')->nullable();
            $table->uuid('closed_by')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->uuid('created_by');
            $table->timestampTz('created_at');
            $table->uuid('updated_by');
            $table->timestampTz('updated_at');
            $table->integer('version');
            $table->unique(['clinic_id', 'number_year', 'number_sequence'], 'plans_number_unique');
            $table->index(['clinic_id', 'patient_id'], 'plans_patient_index');
        });

        DB::statement("ALTER TABLE treatment.plans ADD CONSTRAINT plans_status_check CHECK (status IN ('draft', 'refused', 'discarded'))");
        DB::statement('ALTER TABLE treatment.plans ADD CONSTRAINT plans_validity_check CHECK (validity_days BETWEEN 1 AND 365)');
        DB::statement('ALTER TABLE treatment.plans ADD CONSTRAINT plans_notes_check CHECK (notes IS NULL OR char_length(notes) <= 1000)');
        DB::statement('ALTER TABLE treatment.plans ADD CONSTRAINT plans_refusal_check CHECK (refusal_reason IS NULL OR char_length(refusal_reason) <= 500)');
        DB::statement("ALTER TABLE treatment.plans ADD CONSTRAINT plans_discount_check CHECK ((discount_kind IS NULL AND discount_value IS NULL) OR (discount_kind = 'amount' AND discount_value > 0) OR (discount_kind = 'percent' AND discount_value BETWEEN 1 AND 10000))");

        Schema::create('treatment.plan_items', function (Blueprint $table): void {
            $table->uuid('item_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('plan_id');
            $table->integer('position');
            $table->uuid('procedure_id');
            $table->text('description');
            $table->bigInteger('unit_price_cents');
            $table->integer('quantity');
            $table->jsonb('teeth');
            $table->text('region')->nullable();
            $table->jsonb('faces');
            $table->foreign('plan_id')->references('plan_id')->on('treatment.plans');
            $table->unique(['plan_id', 'position'], 'plan_items_position_unique');
        });

        DB::statement('ALTER TABLE treatment.plan_items ADD CONSTRAINT plan_items_description_check CHECK (char_length(description) BETWEEN 1 AND 200)');
        DB::statement('ALTER TABLE treatment.plan_items ADD CONSTRAINT plan_items_price_check CHECK (unit_price_cents BETWEEN 0 AND 999999999)');
        DB::statement('ALTER TABLE treatment.plan_items ADD CONSTRAINT plan_items_quantity_check CHECK (quantity BETWEEN 1 AND 99)');
        DB::statement("ALTER TABLE treatment.plan_items ADD CONSTRAINT plan_items_region_check CHECK (region IS NULL OR region IN ('upper_arch', 'lower_arch', 'sextant_1', 'sextant_2', 'sextant_3', 'sextant_4', 'sextant_5', 'sextant_6', 'whole_mouth'))");

        Schema::create('treatment.plan_numbers', function (Blueprint $table): void {
            $table->uuid('clinic_id');
            $table->integer('year');
            $table->integer('last_sequence');
            $table->primary(['clinic_id', 'year']);
        });

        DB::statement('ALTER TABLE treatment.plans ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE treatment.plans FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON treatment.plans
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('ALTER TABLE treatment.plan_items ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE treatment.plan_items FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON treatment.plan_items
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('ALTER TABLE treatment.plan_numbers ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE treatment.plan_numbers FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON treatment.plan_numbers
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON treatment.plans TO odonto_app');
        DB::statement('GRANT SELECT, INSERT, DELETE ON treatment.plan_items TO odonto_app');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON treatment.plan_numbers TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('treatment.plan_numbers');
        Schema::dropIfExists('treatment.plan_items');
        Schema::dropIfExists('treatment.plans');
    }
};
