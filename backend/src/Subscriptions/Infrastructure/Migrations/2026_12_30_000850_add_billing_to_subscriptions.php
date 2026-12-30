<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * What the invoices need from the subscription (RN-ASS-050, RN-ASS-005):
 *
 * - next_cycle_on: the day of the next invoice. A cycle that starts while the
 *   account is blocked is passed over, never charged later (CA-ASS-020);
 * - billed_plan_version and new_price_from: an account moved to a newer version
 *   takes its limits at once, but keeps the old price in invoices issued before
 *   new_price_from, 30 days after the notice.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE subscriptions.subscriptions
            ADD COLUMN next_cycle_on date, ADD COLUMN billed_plan_version integer, ADD COLUMN new_price_from date');
        // The migrator is under FORCE RLS: the rows that exist are filled account by account.
        DB::statement('ALTER TABLE subscriptions.subscriptions NO FORCE ROW LEVEL SECURITY');
        DB::statement('UPDATE subscriptions.subscriptions SET next_cycle_on = first_cycle_on, billed_plan_version = plan_version');
        DB::statement('ALTER TABLE subscriptions.subscriptions FORCE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE subscriptions.subscriptions ALTER COLUMN next_cycle_on SET NOT NULL, ALTER COLUMN billed_plan_version SET NOT NULL');

        DB::statement('ALTER TABLE subscriptions.subscriptions ADD CONSTRAINT subscriptions_next_cycle_check CHECK (next_cycle_on >= first_cycle_on)');
        DB::statement('ALTER TABLE subscriptions.subscriptions ADD CONSTRAINT subscriptions_new_price_check CHECK (billed_plan_version = plan_version OR new_price_from IS NOT NULL)');
        DB::statement('ALTER TABLE subscriptions.subscriptions ADD CONSTRAINT subscriptions_billed_version_foreign
            FOREIGN KEY (plan_id, billed_plan_version) REFERENCES subscriptions.plan_versions (plan_id, number)');
        DB::statement('CREATE INDEX subscriptions_next_cycle_index ON subscriptions.subscriptions (next_cycle_on)');

        DB::statement('CREATE OR REPLACE VIEW subscriptions.backoffice_subscriptions WITH (security_barrier) AS
            SELECT s.clinic_id, s.plan_id, p.name AS plan_name, s.plan_version, p.current_version,
                   v.price_cents, v.billing_period, v.max_professionals, v.max_users, v.max_exam_storage_gb,
                   s.trial_ends_on, s.first_cycle_on,
                   s.next_cycle_on, s.new_price_from, b.price_cents AS billed_price_cents, b.billing_period AS billed_period
              FROM subscriptions.subscriptions s
              JOIN subscriptions.plans p ON p.plan_id = s.plan_id
              JOIN subscriptions.plan_versions v ON v.plan_id = s.plan_id AND v.number = s.plan_version
              JOIN subscriptions.plan_versions b ON b.plan_id = s.plan_id AND b.number = s.billed_plan_version');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW subscriptions.backoffice_subscriptions');
        DB::statement('ALTER TABLE subscriptions.subscriptions DROP COLUMN next_cycle_on, DROP COLUMN billed_plan_version, DROP COLUMN new_price_from');
        DB::statement('CREATE VIEW subscriptions.backoffice_subscriptions WITH (security_barrier) AS
            SELECT s.clinic_id, s.plan_id, p.name AS plan_name, s.plan_version, p.current_version,
                   v.price_cents, v.billing_period, v.max_professionals, v.max_users, v.max_exam_storage_gb,
                   s.trial_ends_on, s.first_cycle_on
              FROM subscriptions.subscriptions s
              JOIN subscriptions.plans p ON p.plan_id = s.plan_id
              JOIN subscriptions.plan_versions v ON v.plan_id = s.plan_id AND v.number = s.plan_version');
        DB::statement('REVOKE ALL ON subscriptions.backoffice_subscriptions FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.backoffice_subscriptions TO odonto_backoffice');
    }
};
