<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Prescription templates of the clinic (RN-PRO-040, D-085), with
 * tenant_isolation (rule 8). A catalog, not part of the record: a prescription
 * copies the template into its items, so templates are changed and deleted
 * for good. name_key (lower case, no accents) keeps two templates of a clinic
 * from sharing a name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical.prescription_templates', function (Blueprint $table): void {
            $table->uuid('template_id')->primary();
            $table->uuid('clinic_id');
            $table->text('name');
            $table->text('name_key');
            $table->text('usage');
            $table->text('concentration')->nullable();
            $table->text('presentation')->nullable();
            $table->text('posology')->nullable();
            $table->text('description')->nullable();
            $table->integer('version');
            $table->unique(['clinic_id', 'name_key'], 'prescription_templates_name_unique');
        });

        DB::statement("ALTER TABLE clinical.prescription_templates ADD CONSTRAINT prescription_templates_usage_check CHECK (usage IN ('internal', 'external'))");
        DB::statement('ALTER TABLE clinical.prescription_templates ADD CONSTRAINT prescription_templates_name_check CHECK (char_length(name) BETWEEN 5 AND 150)');
        DB::statement('ALTER TABLE clinical.prescription_templates ADD CONSTRAINT prescription_templates_lines_check CHECK (char_length(concentration) BETWEEN 1 AND 250 AND char_length(presentation) BETWEEN 1 AND 250)');
        DB::statement('ALTER TABLE clinical.prescription_templates ADD CONSTRAINT prescription_templates_texts_check CHECK (char_length(posology) BETWEEN 1 AND 1000 AND char_length(description) BETWEEN 1 AND 1000)');

        DB::statement('ALTER TABLE clinical.prescription_templates ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.prescription_templates FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.prescription_templates
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON clinical.prescription_templates TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical.prescription_templates');
    }
};
