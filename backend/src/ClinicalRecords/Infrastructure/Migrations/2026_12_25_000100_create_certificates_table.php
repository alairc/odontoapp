<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Certificates of attendance (RN-PRO-041, RN-PRO-043, RN-PRO-046,
 * RN-PRO-049, D-085), with tenant_isolation (rule 8). A certificate is never
 * deleted: removing a draft, issuing and annulling are columns (odonto_app has
 * no DELETE). issued_data keeps what an issued certificate prints (patient,
 * Professional with the CRO/UF, clinic, date). patient_id belongs to Patients
 * and the user IDs to IdentityAccess: no FK between schemas (rule 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical.certificates', function (Blueprint $table): void {
            $table->uuid('certificate_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('patient_id');
            $table->uuid('professional_id');
            $table->date('attended_on');
            $table->time('start_time', 0)->nullable();
            $table->time('end_time', 0)->nullable();
            $table->smallInteger('leave_days');
            $table->text('purpose');
            $table->text('other_purpose')->nullable();
            $table->text('cid')->nullable();
            $table->uuid('cid_consent_by')->nullable();
            $table->timestampTz('cid_consent_at', 6)->nullable();
            $table->uuid('created_by');
            $table->timestampTz('created_at', 6);
            $table->uuid('updated_by');
            $table->timestampTz('updated_at', 6);
            $table->timestampTz('issued_at', 6)->nullable();
            $table->jsonb('issued_data')->nullable();
            $table->uuid('annulled_by')->nullable();
            $table->timestampTz('annulled_at', 6)->nullable();
            $table->text('annul_reason')->nullable();
            $table->uuid('removed_by')->nullable();
            $table->timestampTz('removed_at', 6)->nullable();
            $table->integer('version');
            $table->index(['clinic_id', 'patient_id', 'attended_on'], 'certificates_patient_index');
        });

        DB::statement('ALTER TABLE clinical.certificates ADD CONSTRAINT certificates_period_check CHECK ((start_time IS NULL) = (end_time IS NULL) AND (start_time IS NULL OR end_time > start_time))');
        DB::statement('ALTER TABLE clinical.certificates ADD CONSTRAINT certificates_leave_days_check CHECK (leave_days BETWEEN 0 AND 90)');
        DB::statement('ALTER TABLE clinical.certificates ADD CONSTRAINT certificates_purpose_check CHECK (purpose IN (\'work\', \'school\', \'other\') AND (purpose = \'other\') = (other_purpose IS NOT NULL))');
        DB::statement('ALTER TABLE clinical.certificates ADD CONSTRAINT certificates_other_purpose_check CHECK (char_length(other_purpose) BETWEEN 1 AND 100)');
        DB::statement('ALTER TABLE clinical.certificates ADD CONSTRAINT certificates_cid_check CHECK (cid ~ \'^[A-Z][0-9]{2}(\\.[0-9])?$\')');
        DB::statement('ALTER TABLE clinical.certificates ADD CONSTRAINT certificates_cid_consent_check CHECK ((cid IS NULL) = (cid_consent_by IS NULL) AND (cid_consent_by IS NULL) = (cid_consent_at IS NULL))');
        DB::statement('ALTER TABLE clinical.certificates ADD CONSTRAINT certificates_issued_check CHECK ((issued_at IS NULL) = (issued_data IS NULL))');
        DB::statement('ALTER TABLE clinical.certificates ADD CONSTRAINT certificates_annulled_check CHECK ((annulled_at IS NULL) = (annulled_by IS NULL) AND (annulled_at IS NULL) = (annul_reason IS NULL) AND (annulled_at IS NULL OR issued_at IS NOT NULL))');
        DB::statement('ALTER TABLE clinical.certificates ADD CONSTRAINT certificates_reason_check CHECK (char_length(annul_reason) BETWEEN 1 AND 500)');
        DB::statement('ALTER TABLE clinical.certificates ADD CONSTRAINT certificates_removed_check CHECK ((removed_at IS NULL) = (removed_by IS NULL) AND (removed_at IS NULL OR issued_at IS NULL))');

        DB::statement('ALTER TABLE clinical.certificates ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.certificates FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.certificates
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON clinical.certificates TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical.certificates');
    }
};
