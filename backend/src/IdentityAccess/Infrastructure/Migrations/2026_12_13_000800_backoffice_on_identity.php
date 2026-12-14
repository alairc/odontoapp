<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The backoffice on the identity schema (ADR-0004 §4, ADR-0016 §7, T-099 to T-101):
 *
 * - invitations may be revoked: a new invitation of the titular replaces the
 *   pending one (RN-BKO-025), whose link stops working;
 * - odonto_backoffice runs InviteTitular and ChangeTitular inside the tenant of
 *   the account, through tenant_isolation like odonto_app. It reads the
 *   columns of users that are not secrets (never password_hash nor
 *   password_changed_at) and updates only who is the titular;
 * - backoffice_account_members crosses tenants for the list of accounts
 *   (RN-BKO-021): per account, the number of users and the titular, or the
 *   pending invitation of the titular. A view of the table owner (owner_lookup,
 *   T-069), readable only by odonto_backoffice.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE identity.invitations ADD COLUMN revoked_at timestamptz(6)');
        DB::statement('ALTER TABLE identity.invitations ADD CONSTRAINT invitations_revoked_check CHECK (revoked_at IS NULL OR accepted_at IS NULL)');

        DB::statement('GRANT USAGE ON SCHEMA identity TO odonto_backoffice');
        DB::statement('GRANT SELECT (user_id, clinic_id, email, name, kind, is_titular, agenda_color, cro_number, cro_state, version, joined_at, updated_at)
            ON identity.users TO odonto_backoffice');
        DB::statement('GRANT UPDATE (is_titular, version, updated_at) ON identity.users TO odonto_backoffice');
        DB::statement('GRANT SELECT, INSERT ON identity.invitations TO odonto_backoffice');
        DB::statement('GRANT UPDATE (accepted_at, accepted_by, revoked_at, version, updated_at) ON identity.invitations TO odonto_backoffice');
        DB::statement('GRANT SELECT, INSERT ON identity.user_permissions TO odonto_backoffice');
        DB::statement('GRANT EXECUTE ON FUNCTION identity.email_in_use(text) TO odonto_backoffice');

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

        DB::statement('REVOKE ALL ON identity.backoffice_account_members FROM PUBLIC');
        DB::statement('GRANT SELECT ON identity.backoffice_account_members TO odonto_backoffice');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS identity.backoffice_account_members');
        DB::statement('REVOKE EXECUTE ON FUNCTION identity.email_in_use(text) FROM odonto_backoffice');
        DB::statement('REVOKE ALL ON identity.user_permissions, identity.invitations, identity.users FROM odonto_backoffice');
        DB::statement('REVOKE USAGE ON SCHEMA identity FROM odonto_backoffice');
        DB::statement('ALTER TABLE identity.invitations DROP CONSTRAINT IF EXISTS invitations_revoked_check');
        DB::statement('ALTER TABLE identity.invitations DROP COLUMN IF EXISTS revoked_at');
    }
};
