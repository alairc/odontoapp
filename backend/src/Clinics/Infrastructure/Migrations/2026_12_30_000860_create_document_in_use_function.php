<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * clinics.document_in_use(document): whether an account has this CPF or CNPJ,
 * for the sign-up of the site (RN-ASS-022). Like clinic_summary, a SECURITY
 * DEFINER function (ADR-0004 §5, T-069): it answers yes or no, never which account.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE OR REPLACE FUNCTION clinics.document_in_use(p_document text)
            RETURNS boolean
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS $$
                SELECT EXISTS (SELECT 1 FROM clinics.clinics c WHERE c.document = p_document)
            $$');

        DB::statement('REVOKE ALL ON FUNCTION clinics.document_in_use(text) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION clinics.document_in_use(text) TO odonto_app, odonto_backoffice');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS clinics.document_in_use(text)');
    }
};
