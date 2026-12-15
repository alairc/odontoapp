<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Removing a user deactivates them (RN-IAM-015, RN-IAM-036, D-057):
 *
 * - deactivated_at marks the removal; the row stays, so the e-mail stays
 *   reserved (users_email_unique, RN-IAM-011) and the name stays on what the
 *   user recorded. The titular is never removed (RN-IAM-014).
 * - find_login and find_session_user ignore removed users: the login fails like
 *   a wrong password and every open session ends on its next request.
 * - The backoffice counts only active users and sees who is removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE identity.users ADD COLUMN deactivated_at timestamptz(6)');
        DB::statement('ALTER TABLE identity.users ADD CONSTRAINT users_titular_active_check CHECK (NOT (is_titular AND deactivated_at IS NOT NULL))');

        DB::statement('CREATE OR REPLACE FUNCTION identity.find_login(p_email text)
            RETURNS TABLE (user_id uuid, clinic_id uuid, password_hash text)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, public, pg_temp
            AS $$
                SELECT u.user_id, u.clinic_id, u.password_hash
                  FROM identity.users u
                 WHERE u.email = p_email::citext
                   AND u.deactivated_at IS NULL
            $$');

        DB::statement('CREATE OR REPLACE FUNCTION identity.find_session_user(p_user_id uuid)
            RETURNS TABLE (user_id uuid, clinic_id uuid, password_hash text)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, public, pg_temp
            AS $$
                SELECT u.user_id, u.clinic_id, u.password_hash
                  FROM identity.users u
                 WHERE u.user_id = p_user_id
                   AND u.deactivated_at IS NULL
            $$');

        DB::statement('GRANT SELECT (deactivated_at) ON identity.users TO odonto_backoffice');

        DB::statement('CREATE OR REPLACE VIEW identity.backoffice_account_members WITH (security_barrier) AS
            WITH accounts AS (
                SELECT u.clinic_id FROM identity.users u
                UNION
                SELECT i.clinic_id FROM identity.invitations i WHERE i.is_titular
            )
            SELECT a.clinic_id,
                   (SELECT count(*) FROM identity.users c WHERE c.clinic_id = a.clinic_id AND c.deactivated_at IS NULL) AS users_count,
                   t.name AS titular_name,
                   t.email AS titular_email,
                   p.name AS invitation_name,
                   p.email AS invitation_email,
                   p.expires_at AS invitation_expires_at
              FROM accounts a
              LEFT JOIN identity.users t ON t.clinic_id = a.clinic_id AND t.is_titular
              LEFT JOIN LATERAL (
                    SELECT i.name, i.email, i.expires_at
                      FROM identity.invitations i
                     WHERE i.clinic_id = a.clinic_id AND i.is_titular
                       AND i.accepted_at IS NULL AND i.revoked_at IS NULL
                     ORDER BY i.issued_at DESC
                     LIMIT 1
              ) p ON true');
    }

    public function down(): void
    {
        DB::statement('CREATE OR REPLACE VIEW identity.backoffice_account_members WITH (security_barrier) AS
            WITH accounts AS (
                SELECT u.clinic_id FROM identity.users u
                UNION
                SELECT i.clinic_id FROM identity.invitations i WHERE i.is_titular
            )
            SELECT a.clinic_id,
                   (SELECT count(*) FROM identity.users c WHERE c.clinic_id = a.clinic_id) AS users_count,
                   t.name AS titular_name,
                   t.email AS titular_email,
                   p.name AS invitation_name,
                   p.email AS invitation_email,
                   p.expires_at AS invitation_expires_at
              FROM accounts a
              LEFT JOIN identity.users t ON t.clinic_id = a.clinic_id AND t.is_titular
              LEFT JOIN LATERAL (
                    SELECT i.name, i.email, i.expires_at
                      FROM identity.invitations i
                     WHERE i.clinic_id = a.clinic_id AND i.is_titular
                       AND i.accepted_at IS NULL AND i.revoked_at IS NULL
                     ORDER BY i.issued_at DESC
                     LIMIT 1
              ) p ON true');
        DB::statement('REVOKE SELECT (deactivated_at) ON identity.users FROM odonto_backoffice');

        DB::statement('CREATE OR REPLACE FUNCTION identity.find_session_user(p_user_id uuid)
            RETURNS TABLE (user_id uuid, clinic_id uuid, password_hash text)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, public, pg_temp
            AS $$
                SELECT u.user_id, u.clinic_id, u.password_hash FROM identity.users u WHERE u.user_id = p_user_id
            $$');
        DB::statement('CREATE OR REPLACE FUNCTION identity.find_login(p_email text)
            RETURNS TABLE (user_id uuid, clinic_id uuid, password_hash text)
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, public, pg_temp
            AS $$
                SELECT u.user_id, u.clinic_id, u.password_hash FROM identity.users u WHERE u.email = p_email::citext
            $$');

        DB::statement('ALTER TABLE identity.users DROP CONSTRAINT IF EXISTS users_titular_active_check');
        DB::statement('ALTER TABLE identity.users DROP COLUMN IF EXISTS deactivated_at');
    }
};
