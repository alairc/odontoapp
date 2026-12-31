<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * What each account uses (RN-BKO-021, D-095): one row by clinic, only totals,
 * written every night. The routine counts as odonto_app, inside the tenant of
 * the clinic; the backoffice reads the totals through a view. So odonto_backoffice
 * still has no grant on a schema with data of patients (ADR-0016 §7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions.account_usage', function (Blueprint $table): void {
            $table->uuid('clinic_id')->primary();
            $table->integer('patients');
            $table->integer('appointments_in_month');
            $table->bigInteger('exam_storage_bytes');
            $table->timestampTz('counted_at', 6);
        });

        DB::statement('ALTER TABLE subscriptions.account_usage ADD CONSTRAINT account_usage_totals_check CHECK (patients >= 0 AND appointments_in_month >= 0 AND exam_storage_bytes >= 0)');

        DB::statement('ALTER TABLE subscriptions.account_usage ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE subscriptions.account_usage FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON subscriptions.account_usage
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('CREATE POLICY owner_lookup ON subscriptions.account_usage FOR SELECT TO CURRENT_USER USING (true)');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON subscriptions.account_usage TO odonto_app');

        DB::statement('CREATE OR REPLACE VIEW subscriptions.backoffice_usage WITH (security_barrier) AS
            SELECT clinic_id, patients, appointments_in_month, exam_storage_bytes, counted_at FROM subscriptions.account_usage');
        DB::statement('REVOKE ALL ON subscriptions.backoffice_usage FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.backoffice_usage TO odonto_backoffice');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS subscriptions.backoffice_usage');
        Schema::dropIfExists('subscriptions.account_usage');
    }
};
