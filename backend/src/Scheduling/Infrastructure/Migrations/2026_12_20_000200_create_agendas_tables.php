<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Agendas of the professionals (RN-AGE-001) and the versions of their grids
 * (RN-AGE-002, 006, 007, 021), with tenant_isolation (rule 8).
 *
 * - professional_id is a user of IdentityAccess: no FK between schemas (rule 1).
 * - An agenda row exists only after the first change of the grid; before it,
 *   the default grid rules (T-159).
 * - Each version starts on a day; the next one ends it. Days and weekly blocks
 *   are read and written as a whole, so they are jsonb (T-160).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduling.agendas', function (Blueprint $table): void {
            $table->uuid('agenda_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('professional_id');
            $table->integer('version');
            $table->timestampTz('updated_at', 6);
            $table->unique(['clinic_id', 'professional_id'], 'agendas_professional_unique');
        });

        DB::statement('ALTER TABLE scheduling.agendas ADD CONSTRAINT agendas_version_check CHECK (version >= 1)');
        DB::statement('ALTER TABLE scheduling.agendas ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE scheduling.agendas FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON scheduling.agendas
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('GRANT SELECT, INSERT, UPDATE ON scheduling.agendas TO odonto_app');

        Schema::create('scheduling.agenda_grid_versions', function (Blueprint $table): void {
            $table->uuid('agenda_id');
            $table->uuid('clinic_id');
            $table->date('effective_from');
            $table->integer('slot_minutes');
            $table->jsonb('days');
            $table->jsonb('weekly_blocks');
            $table->primary(['agenda_id', 'effective_from']);
            $table->foreign('agenda_id')->references('agenda_id')->on('scheduling.agendas');
        });

        DB::statement('ALTER TABLE scheduling.agenda_grid_versions ADD CONSTRAINT agenda_grid_versions_slot_check CHECK (slot_minutes IN (15, 30, 60))');
        DB::statement("ALTER TABLE scheduling.agenda_grid_versions ADD CONSTRAINT agenda_grid_versions_days_check CHECK (jsonb_typeof(days) = 'array')");
        DB::statement("ALTER TABLE scheduling.agenda_grid_versions ADD CONSTRAINT agenda_grid_versions_blocks_check CHECK (jsonb_typeof(weekly_blocks) = 'array')");
        DB::statement('ALTER TABLE scheduling.agenda_grid_versions ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE scheduling.agenda_grid_versions FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON scheduling.agenda_grid_versions
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('GRANT SELECT, INSERT, DELETE ON scheduling.agenda_grid_versions TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduling.agenda_grid_versions');
        Schema::dropIfExists('scheduling.agendas');
    }
};
