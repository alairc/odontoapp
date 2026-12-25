<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * How each clinic prints its documents (RN-PRO-045, D-085): the paper, A5 or
 * A4. One row at most; a clinic without a row prints in A5. Apart from
 * clinics.clinics, which the backoffice edits, as the logo (T-211).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinics.clinic_document_settings', function (Blueprint $table): void {
            $table->uuid('clinic_id')->primary();
            $table->text('paper_size');
            $table->uuid('changed_by');
            $table->timestampTz('changed_at', 6);
            $table->foreign('clinic_id', 'clinic_document_settings_clinic_fk')->references('clinic_id')->on('clinics.clinics');
        });

        DB::statement("ALTER TABLE clinics.clinic_document_settings ADD CONSTRAINT clinic_document_settings_paper_size_check CHECK (paper_size IN ('A5', 'A4'))");

        DB::statement('ALTER TABLE clinics.clinic_document_settings ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinics.clinic_document_settings FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinics.clinic_document_settings
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON clinics.clinic_document_settings TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinics.clinic_document_settings');
    }
};
