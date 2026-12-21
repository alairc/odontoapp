<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The waiting list for fit-ins (RN-AGE-050 to 052), with tenant_isolation
 * (rule 8). weekdays is a JSON array of ISO weekdays (1 = Monday), empty for
 * any day; professional_id null is "any professional". patient_id belongs to
 * Patients and professional_id, created_by and closed_by to IdentityAccess: no
 * FK between schemas (rule 1). Requests are never deleted: the ones that left
 * the list are the patient's history (RN-AGE-052).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduling.waitlist_requests', function (Blueprint $table): void {
            $table->uuid('request_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('patient_id');
            $table->uuid('professional_id')->nullable();
            $table->jsonb('weekdays');
            $table->text('shift');
            $table->date('until_date')->nullable();
            $table->text('note')->nullable();
            $table->text('status');
            $table->uuid('appointment_id')->nullable();
            $table->uuid('created_by');
            $table->timestampTz('created_at', 6);
            $table->uuid('closed_by')->nullable();
            $table->timestampTz('closed_at', 6)->nullable();
            $table->timestampTz('updated_at', 6);
            $table->integer('version');
            $table->index(['clinic_id', 'status', 'created_at'], 'waitlist_requests_status_index');
            $table->index(['clinic_id', 'patient_id'], 'waitlist_requests_patient_index');
        });

        DB::statement("ALTER TABLE scheduling.waitlist_requests ADD CONSTRAINT waitlist_requests_weekdays_check CHECK (jsonb_typeof(weekdays) = 'array' AND jsonb_array_length(weekdays) <= 7)");
        DB::statement("ALTER TABLE scheduling.waitlist_requests ADD CONSTRAINT waitlist_requests_shift_check CHECK (shift IN ('any', 'morning', 'afternoon'))");
        DB::statement("ALTER TABLE scheduling.waitlist_requests ADD CONSTRAINT waitlist_requests_status_check CHECK (status IN ('open', 'fitted', 'closed'))");
        DB::statement('ALTER TABLE scheduling.waitlist_requests ADD CONSTRAINT waitlist_requests_note_check CHECK (char_length(note) <= 300)');
        DB::statement("ALTER TABLE scheduling.waitlist_requests ADD CONSTRAINT waitlist_requests_fitted_check CHECK ((status = 'fitted') = (appointment_id IS NOT NULL))");
        DB::statement("ALTER TABLE scheduling.waitlist_requests ADD CONSTRAINT waitlist_requests_closed_check CHECK ((status = 'open') = (closed_at IS NULL) AND (closed_at IS NULL) = (closed_by IS NULL))");

        DB::statement('ALTER TABLE scheduling.waitlist_requests ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE scheduling.waitlist_requests FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON scheduling.waitlist_requests
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON scheduling.waitlist_requests TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduling.waitlist_requests');
    }
};
