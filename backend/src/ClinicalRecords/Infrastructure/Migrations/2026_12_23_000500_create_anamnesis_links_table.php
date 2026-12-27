<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Links for the patient to fill the anamnesis online (RN-PRO-016, 017), with
 * tenant_isolation (rule 8). Only the token's SHA-256 is kept. At most one
 * open link (neither used nor revoked) per patient (D-081), held by a partial
 * unique index. The page of the link runs before the tenant is known, so
 * clinical.find_anamnesis_link() turns the hash into the link and clinic IDs
 * only (ADR-0004 §5), as identity.find_invitation() does; the owner_lookup
 * policy lets that function, run as the table owner, read past the tenant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical.anamnesis_links', function (Blueprint $table): void {
            $table->uuid('link_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('patient_id');
            $table->text('token_hash')->unique();
            $table->uuid('issued_by');
            $table->timestampTz('issued_at', 6);
            $table->timestampTz('expires_at', 6);
            $table->timestampTz('used_at', 6)->nullable();
            $table->uuid('anamnesis_id')->nullable();
            $table->uuid('revoked_by')->nullable();
            $table->timestampTz('revoked_at', 6)->nullable();
            $table->integer('version');
        });

        DB::statement('CREATE UNIQUE INDEX anamnesis_links_one_open ON clinical.anamnesis_links (clinic_id, patient_id) WHERE used_at IS NULL AND revoked_at IS NULL');
        DB::statement("ALTER TABLE clinical.anamnesis_links ADD CONSTRAINT anamnesis_links_token_check CHECK (token_hash ~ '^[0-9a-f]{64}$')");
        DB::statement('ALTER TABLE clinical.anamnesis_links ADD CONSTRAINT anamnesis_links_expiry_check CHECK (expires_at > issued_at)');
        DB::statement('ALTER TABLE clinical.anamnesis_links ADD CONSTRAINT anamnesis_links_used_check CHECK ((used_at IS NULL) = (anamnesis_id IS NULL))');
        DB::statement('ALTER TABLE clinical.anamnesis_links ADD CONSTRAINT anamnesis_links_revoked_check CHECK ((revoked_at IS NULL) = (revoked_by IS NULL) AND (revoked_at IS NULL OR used_at IS NULL))');
        DB::statement('ALTER TABLE clinical.anamnesis_links ADD CONSTRAINT anamnesis_links_anamnesis_foreign FOREIGN KEY (anamnesis_id) REFERENCES clinical.anamneses (anamnesis_id)');

        DB::statement('ALTER TABLE clinical.anamnesis_links ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinical.anamnesis_links FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinical.anamnesis_links
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('CREATE POLICY owner_lookup ON clinical.anamnesis_links FOR SELECT TO CURRENT_USER USING (true)');

        DB::statement('GRANT SELECT, INSERT ON clinical.anamnesis_links TO odonto_app');
        DB::statement('GRANT UPDATE (used_at, anamnesis_id, revoked_by, revoked_at, version) ON clinical.anamnesis_links TO odonto_app');

        DB::statement('CREATE OR REPLACE FUNCTION clinical.find_anamnesis_link(p_token_hash text)
            RETURNS TABLE (link_id uuid, clinic_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS $$
                SELECT l.link_id, l.clinic_id
                  FROM clinical.anamnesis_links l
                 WHERE l.token_hash = p_token_hash
            $$');
        DB::statement('REVOKE ALL ON FUNCTION clinical.find_anamnesis_link(text) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION clinical.find_anamnesis_link(text) TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS clinical.find_anamnesis_link(text)');
        Schema::dropIfExists('clinical.anamnesis_links');
    }
};
