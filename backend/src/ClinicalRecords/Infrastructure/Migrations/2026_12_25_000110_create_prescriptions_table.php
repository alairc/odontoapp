<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Prescriptions (RN-PRO-041, RN-PRO-042, RN-PRO-046, RN-PRO-049, D-085), with
 * tenant_isolation (rule 8). The items are a list of copies (1 to 30), kept as
 * jsonb in the order typed; they change only with the draft. A prescription is
 * never deleted: removing a draft, issuing and annulling are columns
 * (odonto_app has no DELETE). issued_data keeps what an issued prescription
 * prints. patient_id belongs to Patients and the user IDs to IdentityAccess:
 * no FK between schemas (rule 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical.prescriptions', function (Blueprint $table): void {
            $table->uuid('prescription_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('patient_id');
            $table->uuid('professional_id');
            $table->jsonb('items');
            $table->text('guidance')->nullable();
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
            $table->index(['clinic_id', 'patient_id', 'created_at'], 'prescriptions_patient_index');
        });

        DB::statement('ALTER TABLE clinical.prescriptions ADD CONSTRAINT prescriptions_items_check CHECK (jsonb_typeof(items) = \'array\' AND jsonb_array_length(items) BETWEEN 1 AND 30)');
        DB::statement('ALTER TABLE clinical.prescriptions ADD CONSTRAINT prescriptions_guidance_check CHECK (char_length(guidance) BETWEEN 1 AND 2000)');
        DB::statement('ALTER TABLE clinical.prescriptions ADD CONSTRAINT prescriptions_issued_check CHECK ((issued_at IS NULL) = (issued_data IS NULL))');
        DB::statement('ALTER TABLE clinical.prescriptions ADD CONSTRAINT prescriptions_annulled_check CHECK ((annulled_at IS NULL) = (annulled_by IS NULL) AND (annulled_at IS NULL) = (annul_reason IS NULL) AND (annulled_at IS NULL OR issued_at IS NOT NULL))');
        DB::statement('ALTER TABLE clinical.prescriptions ADD CONSTRAINT prescriptions_reason_check CHECK (char_length(annul_reason) BETWEEN 1 AND 500)');
        DB::statement('ALTER TABLE clinical.prescriptions ADD CONSTRAINT prescriptions_removed_check CHECK ((removed_at IS NULL) = (removed_by IS NULL) AND (removed_at IS NULL OR issued_at IS NULL))');

        DB::statement('ALTER TABLE clinical.prescriptions ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.prescriptions FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.prescriptions
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON clinical.prescriptions TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical.prescriptions');
    }
};
