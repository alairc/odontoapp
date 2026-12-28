<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The filters each user keeps for the reports (RN-REL-026), with
 * tenant_isolation (rule 8). user_id and the ids inside criteria belong to
 * other modules: no FK between schemas (rule 1). name_key (lower case, no
 * accents) keeps two filters of a user in a report from sharing a name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reporting.saved_filters', function (Blueprint $table): void {
            $table->uuid('filter_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('user_id');
            $table->text('report');
            $table->text('name');
            $table->text('name_key');
            $table->jsonb('criteria');
            $table->text('relative_period')->nullable();
            $table->text('orientation');
            $table->integer('version');
            $table->unique(['clinic_id', 'user_id', 'report', 'name_key'], 'saved_filters_name_unique');
        });

        DB::statement("ALTER TABLE reporting.saved_filters ADD CONSTRAINT saved_filters_report_check CHECK (report IN ('overdue', 'payments', 'birthdays', 'patients_to_return', 'attended_patients'))");
        DB::statement('ALTER TABLE reporting.saved_filters ADD CONSTRAINT saved_filters_name_check CHECK (char_length(name) BETWEEN 3 AND 60)');
        DB::statement("ALTER TABLE reporting.saved_filters ADD CONSTRAINT saved_filters_criteria_check CHECK (jsonb_typeof(criteria) = 'object')");
        DB::statement("ALTER TABLE reporting.saved_filters ADD CONSTRAINT saved_filters_period_check CHECK (relative_period IN ('current_month', 'previous_month', 'last_30_days'))");
        DB::statement("ALTER TABLE reporting.saved_filters ADD CONSTRAINT saved_filters_orientation_check CHECK (orientation IN ('portrait', 'landscape'))");

        DB::statement('ALTER TABLE reporting.saved_filters ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE reporting.saved_filters FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON reporting.saved_filters
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON reporting.saved_filters TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('reporting.saved_filters');
    }
};
