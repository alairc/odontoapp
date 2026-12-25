<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The procedure catalog of the clinic (PRD-005, D-086), with tenant_isolation
 * (rule 8): price tables (RN-CAT-013), procedure groups (RN-CAT-001) and
 * procedures (RN-CAT-002). name_key (lower case, no accents) and code_key
 * (lower case) keep two names or codes of a clinic apart. A removed procedure
 * stays, with removed_at, and frees its name and code (RN-CAT-016). A group
 * and a price table are deleted; a procedure never is.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog.price_tables', function (Blueprint $table): void {
            $table->uuid('table_id')->primary();
            $table->uuid('clinic_id');
            $table->text('name');
            $table->text('name_key');
            $table->boolean('active');
            $table->boolean('particular');
            $table->integer('version');
            $table->unique(['clinic_id', 'name_key'], 'price_tables_name_unique');
        });

        DB::statement('ALTER TABLE catalog.price_tables ADD CONSTRAINT price_tables_name_check CHECK (char_length(name) BETWEEN 3 AND 100)');
        DB::statement('ALTER TABLE catalog.price_tables ADD CONSTRAINT price_tables_particular_active_check CHECK (active OR NOT particular)');
        DB::statement('CREATE UNIQUE INDEX price_tables_one_particular ON catalog.price_tables (clinic_id) WHERE particular');

        Schema::create('catalog.procedure_groups', function (Blueprint $table): void {
            $table->uuid('group_id')->primary();
            $table->uuid('clinic_id');
            $table->text('name');
            $table->text('name_key');
            $table->integer('version');
            $table->unique(['clinic_id', 'name_key'], 'procedure_groups_name_unique');
        });

        DB::statement('ALTER TABLE catalog.procedure_groups ADD CONSTRAINT procedure_groups_name_check CHECK (char_length(name) BETWEEN 3 AND 100)');

        // No foreign key to the group: a removed procedure keeps its group,
        // which may then be deleted (RN-CAT-017). The use cases lock the group.
        Schema::create('catalog.procedures', function (Blueprint $table): void {
            $table->uuid('procedure_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('group_id');
            $table->text('name');
            $table->text('name_key');
            $table->text('code')->nullable();
            $table->text('code_key')->nullable();
            $table->text('tuss_code')->nullable();
            $table->boolean('active');
            $table->timestampTz('removed_at')->nullable();
            $table->integer('version');
            $table->index(['clinic_id', 'group_id'], 'procedures_group_index');
        });

        DB::statement('ALTER TABLE catalog.procedures ADD CONSTRAINT procedures_name_check CHECK (char_length(name) BETWEEN 5 AND 150)');
        DB::statement('ALTER TABLE catalog.procedures ADD CONSTRAINT procedures_code_check CHECK (code IS NULL OR char_length(code) BETWEEN 1 AND 20)');
        DB::statement("ALTER TABLE catalog.procedures ADD CONSTRAINT procedures_tuss_check CHECK (tuss_code IS NULL OR tuss_code ~ '^[0-9]{1,10}$')");
        DB::statement('CREATE UNIQUE INDEX procedures_name_unique ON catalog.procedures (clinic_id, name_key) WHERE removed_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX procedures_code_unique ON catalog.procedures (clinic_id, code_key) WHERE removed_at IS NULL AND code_key IS NOT NULL');

        DB::statement('ALTER TABLE catalog.price_tables ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE catalog.price_tables FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON catalog.price_tables
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('ALTER TABLE catalog.procedure_groups ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE catalog.procedure_groups FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON catalog.procedure_groups
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('ALTER TABLE catalog.procedures ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE catalog.procedures FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON catalog.procedures
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.price_tables TO odonto_app');
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.procedure_groups TO odonto_app');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON catalog.procedures TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.procedures');
        Schema::dropIfExists('catalog.procedure_groups');
        Schema::dropIfExists('catalog.price_tables');
    }
};
