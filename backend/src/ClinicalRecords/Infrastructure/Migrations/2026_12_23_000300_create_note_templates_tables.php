<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Evolution templates of the clinic: categories and their phrases, in order
 * (RN-PRO-003), with tenant_isolation (rule 8). They are a catalog, not part of
 * the record: a phrase is copied into the evolution, so templates are changed
 * and deleted freely. name_key (lower case, no accents) keeps two categories of
 * a clinic from sharing a name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical.note_template_categories', function (Blueprint $table): void {
            $table->uuid('category_id')->primary();
            $table->uuid('clinic_id');
            $table->text('name');
            $table->text('name_key');
            $table->integer('version');
            $table->unique(['clinic_id', 'name_key'], 'note_template_categories_name_unique');
        });

        DB::statement('ALTER TABLE clinical.note_template_categories ADD CONSTRAINT note_template_categories_name_check CHECK (char_length(name) BETWEEN 1 AND 100)');

        Schema::create('clinical.note_template_phrases', function (Blueprint $table): void {
            $table->uuid('category_id');
            $table->integer('position');
            $table->uuid('clinic_id');
            $table->text('text');
            $table->primary(['category_id', 'position']);
            $table->foreign('category_id')->references('category_id')->on('clinical.note_template_categories')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE clinical.note_template_phrases ADD CONSTRAINT note_template_phrases_position_check CHECK (position >= 1)');
        DB::statement('ALTER TABLE clinical.note_template_phrases ADD CONSTRAINT note_template_phrases_text_check CHECK (char_length(text) BETWEEN 1 AND 250)');

        DB::statement('ALTER TABLE clinical.note_template_categories ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.note_template_categories FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.note_template_categories
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('ALTER TABLE clinical.note_template_phrases ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.note_template_phrases FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.note_template_phrases
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON clinical.note_template_categories TO odonto_app');
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON clinical.note_template_phrases TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical.note_template_phrases');
        Schema::dropIfExists('clinical.note_template_categories');
    }
};
