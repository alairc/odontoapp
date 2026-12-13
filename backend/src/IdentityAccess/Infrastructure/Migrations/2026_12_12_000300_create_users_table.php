<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Users of the clinics (RN-IAM-010 to 019), with tenant_isolation (rule 8).
 *
 * - The e-mail is the login, unique on the whole platform and without case
 *   (RN-IAM-011, D-027): citext, and an index without clinic_id (T-070).
 * - One titular per clinic (RN-IAM-014): partial unique index.
 * - Agenda colour and CRO only for professionals (RN-IAM-013, RN-IAM-016).
 * - owner_lookup lets only the table owner read every row, for the SECURITY
 *   DEFINER login functions (T-069); odonto_app stays under tenant_isolation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity.users', function (Blueprint $table): void {
            $table->uuid('user_id')->primary();
            $table->uuid('clinic_id');
            $table->text('name');
            $table->text('kind');
            $table->boolean('is_titular');
            $table->text('agenda_color')->nullable();
            $table->text('cro_number')->nullable();
            $table->text('cro_state')->nullable();
            $table->text('password_hash');
            $table->integer('version');
            $table->timestampTz('joined_at', 6);
            $table->timestampTz('password_changed_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->index('clinic_id', 'users_clinic_id_index');
        });

        DB::statement('ALTER TABLE identity.users ADD COLUMN email citext NOT NULL');
        DB::statement('CREATE UNIQUE INDEX users_email_unique ON identity.users (email)');
        DB::statement('CREATE UNIQUE INDEX users_one_titular_per_clinic ON identity.users (clinic_id) WHERE is_titular');

        DB::statement("ALTER TABLE identity.users ADD CONSTRAINT users_kind_check CHECK (kind IN ('professional', 'collaborator'))");
        DB::statement("ALTER TABLE identity.users ADD CONSTRAINT users_agenda_color_check CHECK (agenda_color IN ('dark_green', 'gray', 'green', 'blue', 'yellow', 'red'))");
        DB::statement("ALTER TABLE identity.users ADD CONSTRAINT users_professional_fields_check CHECK (
            (kind = 'professional' AND agenda_color IS NOT NULL)
            OR (kind = 'collaborator' AND agenda_color IS NULL AND cro_number IS NULL AND cro_state IS NULL))");
        DB::statement('ALTER TABLE identity.users ADD CONSTRAINT users_cro_check CHECK ((cro_number IS NULL) = (cro_state IS NULL))');
        DB::statement('ALTER TABLE identity.users ADD CONSTRAINT users_version_check CHECK (version >= 1)');

        DB::statement('ALTER TABLE identity.users ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE identity.users FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON identity.users
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('CREATE POLICY owner_lookup ON identity.users FOR SELECT TO CURRENT_USER USING (true)');

        DB::statement('GRANT SELECT, INSERT, UPDATE ON identity.users TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('identity.users');
    }
};
