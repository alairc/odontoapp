<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The application of the clinics reads the limits of its own plan (RN-ASS-007
 * to RN-ASS-012): its subscription, under tenant_isolation, and the limits of a
 * version through plan_version_limits, which has neither account nor price.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('GRANT SELECT ON subscriptions.subscriptions TO odonto_app');

        DB::statement('CREATE OR REPLACE VIEW subscriptions.plan_version_limits WITH (security_barrier) AS
            SELECT plan_id, number, max_professionals, max_users, max_exam_storage_gb
              FROM subscriptions.plan_versions');
        DB::statement('REVOKE ALL ON subscriptions.plan_version_limits FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.plan_version_limits TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS subscriptions.plan_version_limits');
        DB::statement('REVOKE SELECT ON subscriptions.subscriptions FROM odonto_app');
    }
};
