<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Lookups that run before the tenant is known (ADR-0004 §5). Each one is a
 * SECURITY DEFINER function owned by the table owner, with a fixed search_path,
 * returning only the columns the login, the session or the invitation link
 * need. odonto_app may execute them and never reads another clinic's rows.
 *
 * The search_path is fixed: pg_catalog first, then public only for the citext
 * extension (its type and operators), which odonto_app cannot create objects in
 * (checked by IdentitySchemaTest).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE OR REPLACE FUNCTION identity.find_login(p_email text)
            RETURNS TABLE (user_id uuid, clinic_id uuid, password_hash text)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, public, pg_temp
            AS $$
                SELECT u.user_id, u.clinic_id, u.password_hash
                  FROM identity.users u
                 WHERE u.email = p_email::citext
            $$');

        DB::statement('CREATE OR REPLACE FUNCTION identity.find_session_user(p_user_id uuid)
            RETURNS TABLE (user_id uuid, clinic_id uuid, password_hash text)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, public, pg_temp
            AS $$
                SELECT u.user_id, u.clinic_id, u.password_hash
                  FROM identity.users u
                 WHERE u.user_id = p_user_id
            $$');

        DB::statement('CREATE OR REPLACE FUNCTION identity.email_in_use(p_email text)
            RETURNS boolean
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, public, pg_temp
            AS $$
                SELECT EXISTS (SELECT 1 FROM identity.users u WHERE u.email = p_email::citext)
            $$');

        DB::statement('CREATE OR REPLACE FUNCTION identity.find_invitation(p_token_hash text)
            RETURNS TABLE (invitation_id uuid, clinic_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, public, pg_temp
            AS $$
                SELECT i.invitation_id, i.clinic_id
                  FROM identity.invitations i
                 WHERE i.token_hash = p_token_hash
            $$');

        DB::statement('REVOKE ALL ON FUNCTION identity.find_login(text), identity.find_session_user(uuid), identity.email_in_use(text), identity.find_invitation(text) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION identity.find_login(text), identity.find_session_user(uuid), identity.email_in_use(text), identity.find_invitation(text) TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS identity.find_login(text), identity.find_session_user(uuid), identity.email_in_use(text), identity.find_invitation(text)');
    }
};
