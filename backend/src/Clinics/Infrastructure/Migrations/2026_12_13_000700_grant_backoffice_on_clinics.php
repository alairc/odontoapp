<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The backoffice on the Clinics schema (ADR-0004 §4, ADR-0016 §7, T-099, T-100):
 *
 * - the use cases of Clinics run on odonto_backoffice inside the tenant of the
 *   account, so the role writes clinics.clinics through tenant_isolation, like
 *   odonto_app: no extra policy, no BYPASSRLS;
 * - the list of accounts crosses tenants through backoffice_accounts, a view
 *   owned by the table owner (no security_invoker): it reads every row by the
 *   owner_lookup policy (T-069). Only odonto_backoffice may read it; for
 *   odonto_app it does not exist (checked by RlsCoverageTest).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('GRANT USAGE ON SCHEMA clinics TO odonto_backoffice');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON clinics.clinics TO odonto_backoffice');
        DB::statement('GRANT EXECUTE ON FUNCTION clinics.clinic_summary(uuid) TO odonto_backoffice');

        DB::statement('CREATE OR REPLACE VIEW clinics.backoffice_accounts WITH (security_barrier) AS
            SELECT c.clinic_id, c.contractor_type, c.legal_name, c.document, c.municipal_registration,
                   c.trade_name, c.commercial_phone, c.invoice_email, c.time_zone,
                   c.fiscal_cep, c.fiscal_street, c.fiscal_number, c.fiscal_complement,
                   c.fiscal_district, c.fiscal_city, c.fiscal_state,
                   c.commercial_cep, c.commercial_street, c.commercial_number, c.commercial_complement,
                   c.commercial_district, c.commercial_city, c.commercial_state,
                   c.version, c.registered_at
              FROM clinics.clinics c');

        DB::statement('REVOKE ALL ON clinics.backoffice_accounts FROM PUBLIC');
        DB::statement('GRANT SELECT ON clinics.backoffice_accounts TO odonto_backoffice');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS clinics.backoffice_accounts');
        DB::statement('REVOKE EXECUTE ON FUNCTION clinics.clinic_summary(uuid) FROM odonto_backoffice');
        DB::statement('REVOKE SELECT, INSERT, UPDATE ON clinics.clinics FROM odonto_backoffice');
        DB::statement('REVOKE USAGE ON SCHEMA clinics FROM odonto_backoffice');
    }
};
