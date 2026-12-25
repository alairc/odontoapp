<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The logo of each clinic (RN-PRO-044, D-082): one row at most, replaced whole
 * by a new image and deleted with it, as the object in storage (ADR-0017 §5).
 * Unlike the exam files, a logo is not a clinical record: rows are deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinics.clinic_logos', function (Blueprint $table): void {
            $table->uuid('clinic_id')->primary();
            $table->uuid('logo_id');
            $table->text('type');
            $table->integer('size_bytes');
            $table->uuid('uploaded_by');
            $table->timestampTz('uploaded_at', 6);
            $table->unique('logo_id', 'clinic_logos_logo_id_unique');
            $table->foreign('clinic_id', 'clinic_logos_clinic_fk')->references('clinic_id')->on('clinics.clinics');
        });

        DB::statement("ALTER TABLE clinics.clinic_logos ADD CONSTRAINT clinic_logos_type_check CHECK (type IN ('png', 'jpeg'))");
        DB::statement('ALTER TABLE clinics.clinic_logos ADD CONSTRAINT clinic_logos_size_check CHECK (size_bytes BETWEEN 1 AND 2097152)');

        DB::statement('ALTER TABLE clinics.clinic_logos ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinics.clinic_logos FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinics.clinic_logos
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON clinics.clinic_logos TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinics.clinic_logos');
    }
};
