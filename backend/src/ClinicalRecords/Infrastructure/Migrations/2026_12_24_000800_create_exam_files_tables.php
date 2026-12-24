<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Exam result files (RN-PRO-030 to 034, ADR-0017) and the bytes each clinic
 * keeps (RN-ASS-009), with tenant_isolation (rule 8). A file belongs to a
 * request of the same schema, so a real FK. It is never deleted: removal is
 * a column, and the object stays in storage (RN-PRO-033). The use is one row
 * per clinic, locked by each upload, and never goes down until the purge.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical.exam_files', function (Blueprint $table): void {
            $table->uuid('file_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('request_id');
            $table->uuid('patient_id');
            $table->text('type');
            $table->text('name');
            $table->bigInteger('size_bytes');
            $table->text('storage_key');
            $table->uuid('uploaded_by');
            $table->timestampTz('uploaded_at', 6);
            $table->uuid('removed_by')->nullable();
            $table->timestampTz('removed_at', 6)->nullable();
            $table->integer('version');
            $table->unique('storage_key');
            $table->index(['request_id'], 'exam_files_request_index');
            $table->foreign('request_id')->references('request_id')->on('clinical.exam_requests');
        });

        DB::statement("ALTER TABLE clinical.exam_files ADD CONSTRAINT exam_files_type_check CHECK (type IN ('jpeg', 'png', 'heic', 'pdf', 'dicom'))");
        DB::statement('ALTER TABLE clinical.exam_files ADD CONSTRAINT exam_files_name_check CHECK (char_length(name) BETWEEN 1 AND 200)');
        DB::statement('ALTER TABLE clinical.exam_files ADD CONSTRAINT exam_files_size_check CHECK (size_bytes BETWEEN 1 AND 52428800)');
        DB::statement('ALTER TABLE clinical.exam_files ADD CONSTRAINT exam_files_removed_check CHECK ((removed_at IS NULL) = (removed_by IS NULL))');

        Schema::create('clinical.exam_storage_usage', function (Blueprint $table): void {
            $table->uuid('clinic_id')->primary();
            $table->bigInteger('used_bytes');
        });

        DB::statement('ALTER TABLE clinical.exam_storage_usage ADD CONSTRAINT exam_storage_usage_used_check CHECK (used_bytes >= 0)');

        DB::statement('ALTER TABLE clinical.exam_files ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.exam_files FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.exam_files
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('ALTER TABLE clinical.exam_storage_usage ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.exam_storage_usage FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.exam_storage_usage
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON clinical.exam_files TO odonto_app');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON clinical.exam_storage_usage TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical.exam_storage_usage');
        Schema::dropIfExists('clinical.exam_files');
    }
};
