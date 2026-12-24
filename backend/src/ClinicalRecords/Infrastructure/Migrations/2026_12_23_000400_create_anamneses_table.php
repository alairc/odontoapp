<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Versions of the anamnesis (RN-PRO-010 to 015), with tenant_isolation (rule
 * 8). Each filling is a row; none is deleted or overwritten (RN-PRO-012,
 * ADR-0010): odonto_app may only update the review. The answers are kept as
 * given, with the version of the questionnaire they answer. declared_at is the
 * patient's declaration (RN-PRO-015); filled_by is null when the patient filled
 * it by the link. patient_id and user IDs belong to other schemas: no FK
 * (rule 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical.anamneses', function (Blueprint $table): void {
            $table->uuid('anamnesis_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('patient_id');
            $table->integer('questionnaire_version');
            $table->jsonb('answers');
            $table->text('source');
            $table->uuid('filled_by')->nullable();
            $table->timestampTz('filled_at', 6);
            $table->timestampTz('declared_at', 6);
            $table->uuid('reviewed_by')->nullable();
            $table->timestampTz('reviewed_at', 6)->nullable();
            $table->integer('version');
            $table->index(['clinic_id', 'patient_id', 'filled_at'], 'anamneses_patient_index');
        });

        DB::statement("ALTER TABLE clinical.anamneses ADD CONSTRAINT anamneses_source_check CHECK (source IN ('clinic', 'patient'))");
        DB::statement("ALTER TABLE clinical.anamneses ADD CONSTRAINT anamneses_filled_by_check CHECK ((source = 'clinic') = (filled_by IS NOT NULL))");
        DB::statement("ALTER TABLE clinical.anamneses ADD CONSTRAINT anamneses_review_check CHECK ((reviewed_at IS NULL) = (reviewed_by IS NULL) AND (reviewed_at IS NULL OR source = 'patient'))");
        DB::statement('ALTER TABLE clinical.anamneses ADD CONSTRAINT anamneses_questionnaire_check CHECK (questionnaire_version >= 1)');
        DB::statement("ALTER TABLE clinical.anamneses ADD CONSTRAINT anamneses_answers_check CHECK (jsonb_typeof(answers) = 'object')");

        DB::statement('ALTER TABLE clinical.anamneses ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.anamneses FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.anamneses
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT ON clinical.anamneses TO odonto_app');
        DB::statement('GRANT UPDATE (reviewed_by, reviewed_at, version) ON clinical.anamneses TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical.anamneses');
    }
};
