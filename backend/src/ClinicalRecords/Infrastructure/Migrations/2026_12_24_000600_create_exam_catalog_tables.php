<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Exam catalog of the clinic: groups and their exams (RN-PRO-020, D-082), with
 * tenant_isolation (rule 8). A catalog, not part of the record: a request
 * copies the exam's name. Exams are inactivated, never deleted; a group is
 * deleted only when empty. name_key (lower case, no accents) keeps two groups
 * of a clinic, or two exams of a group, from sharing a name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical.exam_groups', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->uuid('clinic_id');
            $table->text('name');
            $table->text('name_key');
            $table->integer('version');
            $table->unique(['clinic_id', 'name_key'], 'exam_groups_name_unique');
        });

        DB::statement('ALTER TABLE clinical.exam_groups ADD CONSTRAINT exam_groups_name_check CHECK (char_length(name) BETWEEN 1 AND 100)');

        Schema::create('clinical.catalog_exams', function (Blueprint $table): void {
            $table->uuid('exam_id')->primary();
            $table->uuid('group_id');
            $table->uuid('clinic_id');
            $table->text('name');
            $table->text('name_key');
            $table->boolean('active');
            $table->unique(['group_id', 'name_key'], 'catalog_exams_name_unique');
            $table->foreign('group_id')->references('group_id')->on('clinical.exam_groups');
        });

        DB::statement('ALTER TABLE clinical.catalog_exams ADD CONSTRAINT catalog_exams_name_check CHECK (char_length(name) BETWEEN 5 AND 200)');

        DB::statement('ALTER TABLE clinical.exam_groups ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.exam_groups FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.exam_groups
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('ALTER TABLE clinical.catalog_exams ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.catalog_exams FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.catalog_exams
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        // An empty group is deleted; an exam never is (D-082).
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON clinical.exam_groups TO odonto_app');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON clinical.catalog_exams TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical.catalog_exams');
        Schema::dropIfExists('clinical.exam_groups');
    }
};
