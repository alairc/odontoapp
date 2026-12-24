<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * clinics.clinic_summary(clinic_id): the trade name and time zone of one account,
 * readable without a tenant (ClinicDirectory, T-068). A SECURITY DEFINER function
 * runs as the table owner, who is also under FORCE ROW LEVEL SECURITY; the
 * owner_lookup policy lets only the owner read, and only for SELECT (T-069).
 * odonto_app never gets that policy: it calls the function, which returns three
 * columns for one ID.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE POLICY owner_lookup ON clinics.clinics FOR SELECT TO CURRENT_USER USING (true)');

        DB::statement('CREATE OR REPLACE FUNCTION clinics.clinic_summary(p_clinic_id uuid)
            RETURNS TABLE (clinic_id uuid, trade_name text, time_zone text)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS $$
                SELECT c.clinic_id, c.trade_name, c.time_zone
                  FROM clinics.clinics c
                 WHERE c.clinic_id = p_clinic_id
            $$');

        DB::statement('REVOKE ALL ON FUNCTION clinics.clinic_summary(uuid) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION clinics.clinic_summary(uuid) TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS clinics.clinic_summary(uuid)');
        DB::statement('DROP POLICY IF EXISTS owner_lookup ON clinics.clinics');
    }
};
