<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The clinic's own holidays (RN-AGE-040, D-061), with tenant_isolation (rule
 * 8): from one day to another, for every agenda of the clinic, blocking the
 * agenda or only a warning. National holidays are worked out in code and have
 * no rows. created_by belongs to IdentityAccess: no FK between schemas (rule 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduling.clinic_holidays', function (Blueprint $table): void {
            $table->uuid('holiday_id')->primary();
            $table->uuid('clinic_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->text('name');
            $table->boolean('blocks_agenda');
            $table->uuid('created_by');
            $table->timestampTz('created_at', 6);
            $table->index(['clinic_id', 'end_date'], 'clinic_holidays_end_index');
        });

        DB::statement('ALTER TABLE scheduling.clinic_holidays ADD CONSTRAINT clinic_holidays_dates_check CHECK (end_date >= start_date)');
        DB::statement('ALTER TABLE scheduling.clinic_holidays ADD CONSTRAINT clinic_holidays_name_check CHECK (char_length(name) BETWEEN 1 AND 80)');

        DB::statement('ALTER TABLE scheduling.clinic_holidays ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE scheduling.clinic_holidays FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON scheduling.clinic_holidays
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, DELETE ON scheduling.clinic_holidays TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduling.clinic_holidays');
    }
};
