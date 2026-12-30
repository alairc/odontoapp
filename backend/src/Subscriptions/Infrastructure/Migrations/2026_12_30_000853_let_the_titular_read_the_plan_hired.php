<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The name and the prices of the plan the clinic hired (RN-ASS-072), for the
 * application role. The view filters by the tenant itself, since a view reads
 * with the rights of its owner: no other plan can be seen through it.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE OR REPLACE VIEW subscriptions.hired_plan_versions WITH (security_barrier) AS
            SELECT p.plan_id, p.name, v.number, v.price_cents, v.billing_period
              FROM subscriptions.subscriptions s
              JOIN subscriptions.plans p ON p.plan_id = s.plan_id
              JOIN subscriptions.plan_versions v ON v.plan_id = s.plan_id
             WHERE s.clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid");
        DB::statement('REVOKE ALL ON subscriptions.hired_plan_versions FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.hired_plan_versions TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS subscriptions.hired_plan_versions');
    }
};
