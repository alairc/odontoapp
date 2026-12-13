<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Invitation links (RN-IAM-010), with tenant_isolation (rule 8). The token is
 * kept only as its SHA-256 (ADR-0004 §5); the hash is unique on the platform,
 * because the link is resolved before the clinic is known (T-070).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity.invitations', function (Blueprint $table): void {
            $table->uuid('invitation_id')->primary();
            $table->uuid('clinic_id');
            $table->text('token_hash');
            $table->text('name');
            $table->text('kind');
            $table->boolean('is_titular');
            $table->text('agenda_color')->nullable();
            $table->text('cro_number')->nullable();
            $table->text('cro_state')->nullable();
            $table->uuid('invited_by')->nullable();
            $table->timestampTz('issued_at', 6);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('accepted_at', 6)->nullable();
            $table->uuid('accepted_by')->nullable();
            $table->integer('version');
            $table->timestampTz('updated_at', 6);
            $table->unique('token_hash', 'invitations_token_hash_unique');
            $table->index('clinic_id', 'invitations_clinic_id_index');
        });

        DB::statement('ALTER TABLE identity.invitations ADD COLUMN email citext NOT NULL');

        DB::statement("ALTER TABLE identity.invitations ADD CONSTRAINT invitations_token_hash_check CHECK (token_hash ~ '^[0-9a-f]{64}$')");
        DB::statement("ALTER TABLE identity.invitations ADD CONSTRAINT invitations_kind_check CHECK (kind IN ('professional', 'collaborator'))");
        DB::statement("ALTER TABLE identity.invitations ADD CONSTRAINT invitations_agenda_color_check CHECK (agenda_color IN ('dark_green', 'gray', 'green', 'blue', 'yellow', 'red'))");
        DB::statement("ALTER TABLE identity.invitations ADD CONSTRAINT invitations_professional_fields_check CHECK (
            (kind = 'professional' AND agenda_color IS NOT NULL)
            OR (kind = 'collaborator' AND agenda_color IS NULL AND cro_number IS NULL AND cro_state IS NULL))");
        DB::statement('ALTER TABLE identity.invitations ADD CONSTRAINT invitations_accepted_check CHECK ((accepted_at IS NULL) = (accepted_by IS NULL))');
        DB::statement('ALTER TABLE identity.invitations ADD CONSTRAINT invitations_validity_check CHECK (expires_at > issued_at)');
        DB::statement('ALTER TABLE identity.invitations ADD CONSTRAINT invitations_version_check CHECK (version >= 1)');

        DB::statement('ALTER TABLE identity.invitations ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE identity.invitations FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON identity.invitations
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('CREATE POLICY owner_lookup ON identity.invitations FOR SELECT TO CURRENT_USER USING (true)');

        DB::statement('GRANT SELECT, INSERT, UPDATE ON identity.invitations TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('identity.invitations');
    }
};
