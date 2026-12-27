<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Exam requests (RN-PRO-021, RN-PRO-023, D-074, D-082), with tenant_isolation
 * (rule 8). Each requested exam keeps its name as it was; the catalog exam is
 * in the same schema, so a real FK. A request is never deleted: removal and
 * annulment are columns (odonto_app has no DELETE, and no UPDATE on the
 * exams). patient_id belongs to Patients and the user IDs to IdentityAccess:
 * no FK between schemas (rule 1). result_files counts the result files not
 * removed, kept by the files of step 4.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical.exam_requests', function (Blueprint $table): void {
            $table->uuid('request_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('patient_id');
            $table->uuid('requester_id');
            $table->date('requested_on');
            $table->text('note')->nullable();
            $table->uuid('recorded_by');
            $table->timestampTz('recorded_at', 6);
            $table->integer('result_files');
            $table->uuid('removed_by')->nullable();
            $table->timestampTz('removed_at', 6)->nullable();
            $table->uuid('annulled_by')->nullable();
            $table->timestampTz('annulled_at', 6)->nullable();
            $table->text('annul_reason')->nullable();
            $table->integer('version');
            $table->index(['clinic_id', 'patient_id', 'requested_on'], 'exam_requests_patient_index');
        });

        DB::statement('ALTER TABLE clinical.exam_requests ADD CONSTRAINT exam_requests_note_check CHECK (char_length(note) BETWEEN 1 AND 1000)');
        DB::statement('ALTER TABLE clinical.exam_requests ADD CONSTRAINT exam_requests_result_files_check CHECK (result_files >= 0)');
        DB::statement('ALTER TABLE clinical.exam_requests ADD CONSTRAINT exam_requests_removed_check CHECK ((removed_at IS NULL) = (removed_by IS NULL) AND (removed_at IS NULL OR annulled_at IS NULL))');
        DB::statement('ALTER TABLE clinical.exam_requests ADD CONSTRAINT exam_requests_annulled_check CHECK ((annulled_at IS NULL) = (annulled_by IS NULL) AND (annulled_at IS NULL) = (annul_reason IS NULL))');
        DB::statement('ALTER TABLE clinical.exam_requests ADD CONSTRAINT exam_requests_reason_check CHECK (char_length(annul_reason) BETWEEN 1 AND 500)');

        Schema::create('clinical.exam_request_exams', function (Blueprint $table): void {
            $table->uuid('request_id');
            $table->integer('position');
            $table->uuid('clinic_id');
            $table->uuid('exam_id');
            $table->text('name');
            $table->primary(['request_id', 'position']);
            $table->unique(['request_id', 'exam_id']);
            $table->foreign('request_id')->references('request_id')->on('clinical.exam_requests');
            $table->foreign('exam_id')->references('exam_id')->on('clinical.catalog_exams');
        });

        DB::statement('ALTER TABLE clinical.exam_request_exams ADD CONSTRAINT exam_request_exams_position_check CHECK (position BETWEEN 1 AND 50)');
        DB::statement('ALTER TABLE clinical.exam_request_exams ADD CONSTRAINT exam_request_exams_name_check CHECK (char_length(name) BETWEEN 5 AND 200)');

        DB::statement('ALTER TABLE clinical.exam_requests ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.exam_requests FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.exam_requests
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('ALTER TABLE clinical.exam_request_exams ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.exam_request_exams FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.exam_request_exams
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON clinical.exam_requests TO odonto_app');
        DB::statement('GRANT SELECT, INSERT ON clinical.exam_request_exams TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical.exam_request_exams');
        Schema::dropIfExists('clinical.exam_requests');
    }
};
