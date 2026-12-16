<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Password reset links (RN-IAM-035, D-056), with tenant_isolation (rule 8).
 *
 * - Only the SHA-256 of the token is kept, unique on the platform like the
 *   invitation's (T-070).
 * - A link is used once or replaced by a newer one, never both.
 * - find_password_reset resolves the clinic of a link before the tenant is
 *   known (ADR-0004 §5), like find_invitation; owner_lookup lets only the table
 *   owner read every row (T-069).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity.password_resets', function (Blueprint $table): void {
            $table->uuid('reset_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('user_id');
            $table->text('token_hash');
            $table->timestampTz('issued_at', 6);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('used_at', 6)->nullable();
            $table->timestampTz('revoked_at', 6)->nullable();
            $table->integer('version');
            $table->unique('token_hash', 'password_resets_token_hash_unique');
            $table->index(['clinic_id', 'user_id'], 'password_resets_clinic_user_index');
        });

        DB::statement("ALTER TABLE identity.password_resets ADD CONSTRAINT password_resets_token_hash_check CHECK (token_hash ~ '^[0-9a-f]{64}$')");
        DB::statement('ALTER TABLE identity.password_resets ADD CONSTRAINT password_resets_validity_check CHECK (expires_at > issued_at)');
        DB::statement('ALTER TABLE identity.password_resets ADD CONSTRAINT password_resets_used_or_revoked_check CHECK (used_at IS NULL OR revoked_at IS NULL)');
        DB::statement('ALTER TABLE identity.password_resets ADD CONSTRAINT password_resets_version_check CHECK (version >= 1)');

        DB::statement('ALTER TABLE identity.password_resets ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE identity.password_resets FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON identity.password_resets
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('CREATE POLICY owner_lookup ON identity.password_resets FOR SELECT TO CURRENT_USER USING (true)');

        DB::statement('GRANT SELECT, INSERT, UPDATE ON identity.password_resets TO odonto_app');

        DB::statement('CREATE OR REPLACE FUNCTION identity.find_password_reset(p_token_hash text)
            RETURNS TABLE (reset_id uuid, clinic_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, public, pg_temp
            AS $$
                SELECT r.reset_id, r.clinic_id
                  FROM identity.password_resets r
                 WHERE r.token_hash = p_token_hash
            $$');
        DB::statement('REVOKE ALL ON FUNCTION identity.find_password_reset(text) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION identity.find_password_reset(text) TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS identity.find_password_reset(text)');
        Schema::dropIfExists('identity.password_resets');
    }
};
