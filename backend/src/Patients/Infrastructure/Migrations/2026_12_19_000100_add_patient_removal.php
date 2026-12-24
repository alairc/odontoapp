<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Logical removal of a patient (RN-PAC-030): the row stays, with when and by
 * whom it was removed. The CPF of a removed patient is free for a new
 * registration (T-149), so the unique index leaves removed patients out.
 * removed_by is a user of IdentityAccess: no FK between schemas (rule 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients.patients', function (Blueprint $table): void {
            $table->timestampTz('removed_at', 6)->nullable();
            $table->uuid('removed_by')->nullable();
        });

        DB::statement('ALTER TABLE patients.patients ADD CONSTRAINT patients_removal_check CHECK ((removed_at IS NULL) = (removed_by IS NULL))');
        DB::statement('DROP INDEX patients.patients_cpf_unique');
        DB::statement('CREATE UNIQUE INDEX patients_cpf_unique ON patients.patients (clinic_id, cpf) WHERE cpf IS NOT NULL AND removed_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX patients.patients_cpf_unique');
        DB::statement('CREATE UNIQUE INDEX patients_cpf_unique ON patients.patients (clinic_id, cpf) WHERE cpf IS NOT NULL');
        DB::statement('ALTER TABLE patients.patients DROP CONSTRAINT patients_removal_check');

        Schema::table('patients.patients', function (Blueprint $table): void {
            $table->dropColumn(['removed_at', 'removed_by']);
        });
    }
};
