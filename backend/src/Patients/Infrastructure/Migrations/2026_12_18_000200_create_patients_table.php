<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Patients of the clinics (PRD-002 §2.1), with tenant_isolation (rule 8).
 *
 * - Only the name is required (RN-PAC-002).
 * - CPF, phones and CEP are kept as digits (RN-PAC-003 to 005).
 * - The CPF is unique per clinic, not on the platform (RN-PAC-003): the same
 *   person may be a patient of two clinics.
 * - reference_dentist_id is a user of IdentityAccess: no FK between schemas (rule 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients.patients', function (Blueprint $table): void {
            $table->uuid('patient_id')->primary();
            $table->uuid('clinic_id');
            $table->text('name');
            $table->text('cpf')->nullable();
            $table->date('birth_date')->nullable();
            $table->text('gender')->nullable();
            $table->text('marital_status')->nullable();
            $table->text('rg')->nullable();
            $table->text('profession')->nullable();
            $table->text('email')->nullable();
            $table->text('mobile')->nullable();
            $table->text('phone')->nullable();
            $table->text('referral')->nullable();
            $table->text('cep')->nullable();
            $table->text('street')->nullable();
            $table->text('number')->nullable();
            $table->text('complement')->nullable();
            $table->text('district')->nullable();
            $table->text('city')->nullable();
            $table->text('state')->nullable();
            $table->uuid('reference_dentist_id')->nullable();
            $table->text('guardian_name')->nullable();
            $table->text('guardian_cpf')->nullable();
            $table->text('guardian_relationship')->nullable();
            $table->integer('version');
            $table->timestampTz('registered_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->index(['clinic_id', 'registered_at'], 'patients_clinic_registered_index');
        });

        DB::statement('CREATE UNIQUE INDEX patients_cpf_unique ON patients.patients (clinic_id, cpf) WHERE cpf IS NOT NULL');

        DB::statement("ALTER TABLE patients.patients ADD CONSTRAINT patients_cpf_check CHECK (cpf ~ '^[0-9]{11}$')");
        DB::statement("ALTER TABLE patients.patients ADD CONSTRAINT patients_guardian_cpf_check CHECK (guardian_cpf ~ '^[0-9]{11}$')");
        DB::statement("ALTER TABLE patients.patients ADD CONSTRAINT patients_mobile_check CHECK (mobile ~ '^[0-9]{11}$')");
        DB::statement("ALTER TABLE patients.patients ADD CONSTRAINT patients_phone_check CHECK (phone ~ '^[0-9]{10,11}$')");
        DB::statement("ALTER TABLE patients.patients ADD CONSTRAINT patients_cep_check CHECK (cep ~ '^[0-9]{8}$')");
        DB::statement("ALTER TABLE patients.patients ADD CONSTRAINT patients_state_check CHECK (state ~ '^[A-Z]{2}$')");
        DB::statement("ALTER TABLE patients.patients ADD CONSTRAINT patients_gender_check CHECK (gender IN ('female', 'male', 'other', 'not_informed'))");
        DB::statement("ALTER TABLE patients.patients ADD CONSTRAINT patients_marital_status_check CHECK (marital_status IN ('single', 'married', 'stable_union', 'divorced', 'widowed'))");
        DB::statement('ALTER TABLE patients.patients ADD CONSTRAINT patients_version_check CHECK (version >= 1)');

        DB::statement('ALTER TABLE patients.patients ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE patients.patients FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON patients.patients
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON patients.patients TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('patients.patients');
    }
};
