<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Evolutions and addenda (RN-PRO-001 to 007), with tenant_isolation (rule 8).
 * An addendum points to its evolution (same schema, so a real FK) and has no
 * day of visit. Corrections keep what they replaced in clinical_note_versions.
 * Nothing is deleted (ADR-0010): odonto_app has no DELETE on either table and
 * no UPDATE on the versions. patient_id belongs to Patients and the user IDs to
 * IdentityAccess: no FK between schemas (rule 1). An evolution may keep the
 * appointment it came from, with its start as it was (RN-PRO-006); the
 * appointment belongs to Scheduling, so there is no FK either.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical.clinical_notes', function (Blueprint $table): void {
            $table->uuid('note_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('patient_id');
            $table->uuid('addendum_of')->nullable();
            $table->uuid('appointment_id')->nullable();
            $table->timestampTz('appointment_starts_at', 6)->nullable();
            $table->uuid('author_id');
            $table->date('attended_on')->nullable();
            $table->text('text');
            $table->timestampTz('recorded_at', 6);
            $table->uuid('annulled_by')->nullable();
            $table->timestampTz('annulled_at', 6)->nullable();
            $table->text('annul_reason')->nullable();
            $table->integer('version');
            $table->index(['clinic_id', 'patient_id', 'attended_on'], 'clinical_notes_patient_index');
            $table->index(['addendum_of'], 'clinical_notes_addendum_index');
        });

        DB::statement('ALTER TABLE clinical.clinical_notes ADD CONSTRAINT clinical_notes_addendum_of_foreign FOREIGN KEY (addendum_of) REFERENCES clinical.clinical_notes (note_id)');
        DB::statement('ALTER TABLE clinical.clinical_notes ADD CONSTRAINT clinical_notes_text_check CHECK (char_length(text) BETWEEN 1 AND 5000)');
        DB::statement('ALTER TABLE clinical.clinical_notes ADD CONSTRAINT clinical_notes_kind_check CHECK ((addendum_of IS NULL) = (attended_on IS NOT NULL))');
        DB::statement('ALTER TABLE clinical.clinical_notes ADD CONSTRAINT clinical_notes_annulled_check CHECK ((annulled_at IS NULL) = (annulled_by IS NULL) AND (annulled_at IS NULL) = (annul_reason IS NULL))');
        DB::statement('ALTER TABLE clinical.clinical_notes ADD CONSTRAINT clinical_notes_appointment_check CHECK ((appointment_id IS NULL) = (appointment_starts_at IS NULL) AND (appointment_id IS NULL OR addendum_of IS NULL))');
        DB::statement('ALTER TABLE clinical.clinical_notes ADD CONSTRAINT clinical_notes_reason_check CHECK (char_length(annul_reason) BETWEEN 1 AND 500)');

        Schema::create('clinical.clinical_note_versions', function (Blueprint $table): void {
            $table->uuid('note_id');
            $table->integer('number');
            $table->uuid('clinic_id');
            $table->text('text');
            $table->date('attended_on')->nullable();
            $table->uuid('replaced_by');
            $table->timestampTz('replaced_at', 6);
            $table->text('reason');
            $table->primary(['note_id', 'number']);
            $table->foreign('note_id')->references('note_id')->on('clinical.clinical_notes');
        });

        DB::statement('ALTER TABLE clinical.clinical_note_versions ADD CONSTRAINT clinical_note_versions_number_check CHECK (number >= 1)');
        DB::statement('ALTER TABLE clinical.clinical_note_versions ADD CONSTRAINT clinical_note_versions_text_check CHECK (char_length(text) BETWEEN 1 AND 5000)');
        DB::statement('ALTER TABLE clinical.clinical_note_versions ADD CONSTRAINT clinical_note_versions_reason_check CHECK (char_length(reason) BETWEEN 1 AND 500)');

        DB::statement('ALTER TABLE clinical.clinical_notes ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.clinical_notes FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.clinical_notes
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('ALTER TABLE clinical.clinical_note_versions ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.clinical_note_versions FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.clinical_note_versions
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON clinical.clinical_notes TO odonto_app');
        DB::statement('GRANT SELECT, INSERT ON clinical.clinical_note_versions TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical.clinical_note_versions');
        Schema::dropIfExists('clinical.clinical_notes');
    }
};
