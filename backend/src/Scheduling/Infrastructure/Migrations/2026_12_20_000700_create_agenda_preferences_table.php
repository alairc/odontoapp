<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * What each user last chose on the agenda (RN-AGE-042, RN-AGE-046, T-154),
 * with tenant_isolation (rule 8). user_id and the professionals belong to
 * IdentityAccess: no FK between schemas (rule 1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduling.agenda_preferences', function (Blueprint $table): void {
            $table->uuid('user_id')->primary();
            $table->uuid('clinic_id');
            $table->text('agenda_view');
            $table->date('viewed_date')->nullable();
            $table->uuid('professional_id')->nullable();
            $table->jsonb('side_by_side');
            $table->timestampTz('updated_at', 6);
        });

        DB::statement("ALTER TABLE scheduling.agenda_preferences ADD CONSTRAINT agenda_preferences_view_check CHECK (agenda_view IN ('week', 'day', 'side_by_side'))");
        DB::statement("ALTER TABLE scheduling.agenda_preferences ADD CONSTRAINT agenda_preferences_side_by_side_check CHECK (jsonb_typeof(side_by_side) = 'array' AND jsonb_array_length(side_by_side) <= 10)");

        DB::statement('ALTER TABLE scheduling.agenda_preferences ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE scheduling.agenda_preferences FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON scheduling.agenda_preferences
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON scheduling.agenda_preferences TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduling.agenda_preferences');
    }
};
