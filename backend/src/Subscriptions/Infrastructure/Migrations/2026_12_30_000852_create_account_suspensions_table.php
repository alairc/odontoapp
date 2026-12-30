<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The situation of the account (RN-ASS-060 to RN-ASS-066, RN-BKO-023).
 *
 * Only the suspension is stored, in account_suspensions, with tenant_isolation
 * (rule 8): trial, grace and delinquency come from the dates (ADR-0013 §3). It is
 * not in the subscription because an account without a plan is suspended too. A
 * suspension lifted keeps its row.
 *
 * delinquency_announced_on is not the situation: it only remembers that the
 * e-mail and SubscriptionBecameDelinquent already went out.
 *
 * The application reads whether the account is suspended, never the reasons, and
 * the instructions of payment for the delinquency screen (RN-ASS-062).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions.account_suspensions', function (Blueprint $table): void {
            $table->uuid('suspension_id')->primary();
            $table->uuid('clinic_id');
            $table->date('suspended_on');
            $table->timestampTz('suspended_at', 6);
            $table->text('reason');
            $table->date('lifted_on')->nullable();
            $table->timestampTz('lifted_at', 6)->nullable();
            $table->text('lift_reason')->nullable();
            $table->index(['clinic_id', 'suspended_at'], 'account_suspensions_clinic_index');
        });

        DB::statement('ALTER TABLE subscriptions.account_suspensions ADD CONSTRAINT account_suspensions_lift_check CHECK (
            (lifted_at IS NULL) = (lift_reason IS NULL) AND (lifted_at IS NULL) = (lifted_on IS NULL) AND (lifted_at IS NULL OR lifted_at >= suspended_at))');
        DB::statement('CREATE UNIQUE INDEX account_suspensions_in_force_unique ON subscriptions.account_suspensions (clinic_id) WHERE lifted_at IS NULL');

        DB::statement('ALTER TABLE subscriptions.account_suspensions ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE subscriptions.account_suspensions FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON subscriptions.account_suspensions
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('CREATE POLICY owner_lookup ON subscriptions.account_suspensions FOR SELECT TO CURRENT_USER USING (true)');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON subscriptions.account_suspensions TO odonto_backoffice');
        DB::statement('GRANT SELECT (clinic_id, suspended_at, lifted_at) ON subscriptions.account_suspensions TO odonto_app');

        DB::statement('CREATE OR REPLACE VIEW subscriptions.backoffice_suspensions WITH (security_barrier) AS
            SELECT clinic_id, suspended_at, reason FROM subscriptions.account_suspensions WHERE lifted_at IS NULL');
        DB::statement('REVOKE ALL ON subscriptions.backoffice_suspensions FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.backoffice_suspensions TO odonto_backoffice');

        DB::statement('ALTER TABLE subscriptions.subscriptions ADD COLUMN delinquency_announced_on date');
        DB::statement('CREATE OR REPLACE VIEW subscriptions.backoffice_subscriptions WITH (security_barrier) AS
            SELECT s.clinic_id, s.plan_id, p.name AS plan_name, s.plan_version, p.current_version,
                   v.price_cents, v.billing_period, v.max_professionals, v.max_users, v.max_exam_storage_gb,
                   s.trial_ends_on, s.first_cycle_on,
                   s.next_cycle_on, s.new_price_from, b.price_cents AS billed_price_cents, b.billing_period AS billed_period,
                   s.delinquency_announced_on
              FROM subscriptions.subscriptions s
              JOIN subscriptions.plans p ON p.plan_id = s.plan_id
              JOIN subscriptions.plan_versions v ON v.plan_id = s.plan_id AND v.number = s.plan_version
              JOIN subscriptions.plan_versions b ON b.plan_id = s.plan_id AND b.number = s.billed_plan_version');

        DB::statement('GRANT SELECT ON subscriptions.payment_instructions TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('REVOKE SELECT ON subscriptions.payment_instructions FROM odonto_app');
        DB::statement('DROP VIEW subscriptions.backoffice_subscriptions');
        DB::statement('ALTER TABLE subscriptions.subscriptions DROP COLUMN delinquency_announced_on');
        DB::statement('CREATE VIEW subscriptions.backoffice_subscriptions WITH (security_barrier) AS
            SELECT s.clinic_id, s.plan_id, p.name AS plan_name, s.plan_version, p.current_version,
                   v.price_cents, v.billing_period, v.max_professionals, v.max_users, v.max_exam_storage_gb,
                   s.trial_ends_on, s.first_cycle_on,
                   s.next_cycle_on, s.new_price_from, b.price_cents AS billed_price_cents, b.billing_period AS billed_period
              FROM subscriptions.subscriptions s
              JOIN subscriptions.plans p ON p.plan_id = s.plan_id
              JOIN subscriptions.plan_versions v ON v.plan_id = s.plan_id AND v.number = s.plan_version
              JOIN subscriptions.plan_versions b ON b.plan_id = s.plan_id AND b.number = s.billed_plan_version');
        DB::statement('REVOKE ALL ON subscriptions.backoffice_subscriptions FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.backoffice_subscriptions TO odonto_backoffice');
        DB::statement('DROP VIEW subscriptions.backoffice_suspensions');
        Schema::drop('subscriptions.account_suspensions');
    }
};
