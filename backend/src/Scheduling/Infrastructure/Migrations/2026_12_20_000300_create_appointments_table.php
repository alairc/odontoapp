<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Appointments of the agendas (PRD-003 §2.2), with tenant_isolation (rule 8).
 *
 * - Two active appointments of the same professional never overlap (RN-AGE-010,
 *   T-156): an exclusion constraint on [starts_at, ends_at), end exclusive
 *   (RN-AGE-004), only for the statuses that keep the time (RN-AGE-032). It
 *   holds under concurrency, where a check in the application does not (CA-AGE-003).
 * - The equality on uuid inside a GiST index needs btree_gist, a trusted
 *   extension the owner of the database creates.
 * - professional_id, patient_id and created_by belong to other modules: no FK
 *   between schemas (rule 1). There is no FK to scheduling.agendas either: an
 *   agenda only gets a row on its first grid change (T-159).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist WITH SCHEMA public');

        Schema::create('scheduling.appointments', function (Blueprint $table): void {
            $table->uuid('appointment_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('professional_id');
            $table->text('kind');
            $table->uuid('patient_id')->nullable();
            $table->text('description')->nullable();
            $table->text('note')->nullable();
            $table->timestampTz('starts_at', 6);
            $table->timestampTz('ends_at', 6);
            $table->text('status');
            $table->uuid('created_by');
            $table->integer('version');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->index(['clinic_id', 'professional_id', 'starts_at'], 'appointments_professional_starts_index');
        });

        DB::statement('CREATE INDEX appointments_patient_starts_index ON scheduling.appointments (clinic_id, patient_id, starts_at) WHERE patient_id IS NOT NULL');

        DB::statement("ALTER TABLE scheduling.appointments ADD CONSTRAINT appointments_kind_check CHECK (kind IN ('treatment', 'commitment'))");
        DB::statement("ALTER TABLE scheduling.appointments ADD CONSTRAINT appointments_status_check CHECK (status IN ('scheduled', 'confirmed', 'cancelled', 'missed', 'attended'))");
        DB::statement("ALTER TABLE scheduling.appointments ADD CONSTRAINT appointments_patient_check CHECK ((kind = 'treatment') = (patient_id IS NOT NULL))");
        DB::statement("ALTER TABLE scheduling.appointments ADD CONSTRAINT appointments_description_check CHECK ((kind = 'commitment') = (description IS NOT NULL) AND char_length(description) <= 300)");
        DB::statement('ALTER TABLE scheduling.appointments ADD CONSTRAINT appointments_note_check CHECK (char_length(note) <= 300)');
        DB::statement('ALTER TABLE scheduling.appointments ADD CONSTRAINT appointments_interval_check CHECK (ends_at > starts_at)');
        DB::statement('ALTER TABLE scheduling.appointments ADD CONSTRAINT appointments_version_check CHECK (version >= 1)');
        DB::statement("ALTER TABLE scheduling.appointments ADD CONSTRAINT appointments_no_overlap
            EXCLUDE USING gist (clinic_id WITH =, professional_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&)
            WHERE (status IN ('scheduled', 'confirmed', 'attended'))");

        DB::statement('ALTER TABLE scheduling.appointments ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE scheduling.appointments FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON scheduling.appointments
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON scheduling.appointments TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduling.appointments');
    }
};
