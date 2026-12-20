<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * One-off blocks of the agendas (RN-AGE-022), with tenant_isolation (rule 8):
 * from one day to another, the same hours on each day, in minutes since
 * midnight, or the whole day when both are null. professional_id and
 * created_by belong to IdentityAccess: no FK between schemas (rule 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduling.agenda_blocks', function (Blueprint $table): void {
            $table->uuid('block_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('professional_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->smallInteger('start_minute')->nullable();
            $table->smallInteger('end_minute')->nullable();
            $table->text('reason')->nullable();
            $table->uuid('created_by');
            $table->timestampTz('created_at', 6);
            $table->index(['clinic_id', 'professional_id', 'end_date'], 'agenda_blocks_professional_end_index');
        });

        DB::statement('ALTER TABLE scheduling.agenda_blocks ADD CONSTRAINT agenda_blocks_dates_check CHECK (end_date >= start_date)');
        DB::statement('ALTER TABLE scheduling.agenda_blocks ADD CONSTRAINT agenda_blocks_hours_check CHECK ((start_minute IS NULL) = (end_minute IS NULL) AND start_minute >= 0 AND end_minute <= 1439 AND end_minute > start_minute)');
        DB::statement('ALTER TABLE scheduling.agenda_blocks ADD CONSTRAINT agenda_blocks_reason_check CHECK (char_length(reason) <= 300)');

        DB::statement('ALTER TABLE scheduling.agenda_blocks ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE scheduling.agenda_blocks FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON scheduling.agenda_blocks
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, DELETE ON scheduling.agenda_blocks TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduling.agenda_blocks');
    }
};
