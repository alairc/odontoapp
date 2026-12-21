<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The old time of each rescheduled appointment (RN-AGE-013), with
 * tenant_isolation (rule 8): a rescheduling frees that time, and the agenda
 * shows the waiting-list requests that suit it (RN-AGE-051). change_id is the
 * id of the AppointmentRescheduled event.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduling.appointment_time_changes', function (Blueprint $table): void {
            $table->uuid('change_id')->primary();
            $table->uuid('appointment_id');
            $table->uuid('clinic_id');
            $table->uuid('professional_id');
            $table->timestampTz('from_starts_at', 6);
            $table->timestampTz('from_ends_at', 6);
            $table->timestampTz('changed_at', 6);
            $table->index(['clinic_id', 'professional_id', 'from_starts_at'], 'appointment_time_changes_professional_index');
        });

        DB::statement('ALTER TABLE scheduling.appointment_time_changes ADD CONSTRAINT appointment_time_changes_time_check CHECK (from_ends_at > from_starts_at)');

        DB::statement('ALTER TABLE scheduling.appointment_time_changes ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE scheduling.appointment_time_changes FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON scheduling.appointment_time_changes
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT ON scheduling.appointment_time_changes TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduling.appointment_time_changes');
    }
};
