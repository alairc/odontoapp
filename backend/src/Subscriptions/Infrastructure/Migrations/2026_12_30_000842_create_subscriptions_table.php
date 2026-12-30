<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The subscription of each account (RN-ASS-025, RN-ASS-040), with
 * tenant_isolation (rule 8): the version of the plan it hired, the last day of
 * the trial and the day its first cycle starts. An account without a row is
 * "sem plano".
 *
 * The backoffice reads across accounts through backoffice_subscriptions, a view
 * of the table owner (owner_lookup, T-069) that odonto_app may not read (T-100).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions.subscriptions', function (Blueprint $table): void {
            $table->uuid('subscription_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('plan_id');
            $table->integer('plan_version');
            $table->date('trial_ends_on');
            $table->date('first_cycle_on');
            $table->integer('version');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique('clinic_id', 'subscriptions_clinic_unique');
            $table->index(['plan_id', 'plan_version'], 'subscriptions_plan_index');
            $table->foreign(['plan_id', 'plan_version'])->references(['plan_id', 'number'])->on('subscriptions.plan_versions');
        });

        DB::statement('ALTER TABLE subscriptions.subscriptions ADD CONSTRAINT subscriptions_first_cycle_check CHECK (first_cycle_on > trial_ends_on)');
        DB::statement('ALTER TABLE subscriptions.subscriptions ADD CONSTRAINT subscriptions_version_check CHECK (version >= 1)');

        DB::statement('ALTER TABLE subscriptions.subscriptions ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE subscriptions.subscriptions FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON subscriptions.subscriptions
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('CREATE POLICY owner_lookup ON subscriptions.subscriptions FOR SELECT TO CURRENT_USER USING (true)');

        DB::statement('GRANT SELECT, INSERT, UPDATE ON subscriptions.subscriptions TO odonto_backoffice');

        DB::statement('CREATE OR REPLACE VIEW subscriptions.backoffice_subscriptions WITH (security_barrier) AS
            SELECT s.clinic_id, s.plan_id, p.name AS plan_name, s.plan_version, p.current_version,
                   v.price_cents, v.billing_period, v.max_professionals, v.max_users, v.max_exam_storage_gb,
                   s.trial_ends_on, s.first_cycle_on
              FROM subscriptions.subscriptions s
              JOIN subscriptions.plans p ON p.plan_id = s.plan_id
              JOIN subscriptions.plan_versions v ON v.plan_id = s.plan_id AND v.number = s.plan_version');
        DB::statement('REVOKE ALL ON subscriptions.backoffice_subscriptions FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.backoffice_subscriptions TO odonto_backoffice');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS subscriptions.backoffice_subscriptions');
        Schema::dropIfExists('subscriptions.subscriptions');
    }
};
