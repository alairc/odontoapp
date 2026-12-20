<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The "reminder done" mark of an appointment, with who and when (RN-AGE-031),
 * and the history of its status changes (RN-AGE-034, RN-AGE-036), with
 * tenant_isolation (rule 8). changed_by and reminder_done_by are users of
 * IdentityAccess: no FK between schemas (rule 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scheduling.appointments', function (Blueprint $table): void {
            $table->timestampTz('reminder_done_at', 6)->nullable();
            $table->uuid('reminder_done_by')->nullable();
        });

        DB::statement('ALTER TABLE scheduling.appointments ADD CONSTRAINT appointments_reminder_check CHECK ((reminder_done_at IS NULL) = (reminder_done_by IS NULL))');

        Schema::create('scheduling.appointment_status_changes', function (Blueprint $table): void {
            $table->uuid('change_id')->primary();
            $table->uuid('appointment_id');
            $table->uuid('clinic_id');
            $table->text('from_status');
            $table->text('to_status');
            $table->text('reason')->nullable();
            $table->uuid('changed_by');
            $table->timestampTz('changed_at', 6);
            $table->index(['appointment_id', 'changed_at'], 'appointment_status_changes_appointment_index');
            $table->foreign('appointment_id')->references('appointment_id')->on('scheduling.appointments');
        });

        DB::statement("ALTER TABLE scheduling.appointment_status_changes ADD CONSTRAINT appointment_status_changes_from_check CHECK (from_status IN ('scheduled', 'confirmed', 'cancelled', 'missed', 'attended'))");
        DB::statement("ALTER TABLE scheduling.appointment_status_changes ADD CONSTRAINT appointment_status_changes_to_check CHECK (to_status IN ('scheduled', 'confirmed', 'cancelled', 'missed', 'attended') AND to_status <> from_status)");
        DB::statement('ALTER TABLE scheduling.appointment_status_changes ADD CONSTRAINT appointment_status_changes_reason_check CHECK (char_length(reason) <= 300)');

        DB::statement('ALTER TABLE scheduling.appointment_status_changes ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE scheduling.appointment_status_changes FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON scheduling.appointment_status_changes
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT ON scheduling.appointment_status_changes TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduling.appointment_status_changes');
        DB::statement('ALTER TABLE scheduling.appointments DROP CONSTRAINT appointments_reminder_check');

        Schema::table('scheduling.appointments', function (Blueprint $table): void {
            $table->dropColumn(['reminder_done_at', 'reminder_done_by']);
        });
    }
};
