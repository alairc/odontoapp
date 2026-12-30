<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The requests of the clinics to change plans (RN-ASS-070), with
 * tenant_isolation (rule 8). One open request for each account.
 *
 * - The application asks and marks the previous one as replaced. It never sees
 *   why the backoffice refused, and it cannot write on the subscription.
 * - exam_storage_bytes is the use on the day of the request: odonto_backoffice
 *   has no grant on the clinical schema (ADR-0004), and needs it for RN-ASS-011.
 * - site_plans gains the number of the version the titular sees and asks for.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE OR REPLACE VIEW subscriptions.site_plans WITH (security_barrier) AS
            SELECT p.plan_id, p.name, p.description, v.price_cents, v.billing_period,
                   v.max_professionals, v.max_users, v.max_exam_storage_gb, v.number AS version
              FROM subscriptions.plans p
              JOIN subscriptions.plan_versions v ON v.plan_id = p.plan_id AND v.number = p.current_version
             WHERE p.active AND p.visible_on_site');

        Schema::create('subscriptions.plan_change_requests', function (Blueprint $table): void {
            $table->uuid('request_id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('from_plan_id');
            $table->integer('from_plan_version');
            $table->uuid('plan_id');
            $table->integer('plan_version');
            $table->text('plan_name');
            $table->bigInteger('price_cents');
            $table->text('billing_period');
            $table->bigInteger('exam_storage_bytes');
            $table->uuid('requested_by');
            $table->timestampTz('requested_at', 6);
            $table->text('status');
            $table->timestampTz('decided_at', 6)->nullable();
            $table->text('rejection_reason')->nullable();
            $table->integer('version');
            $table->index(['clinic_id', 'requested_at'], 'plan_change_requests_clinic_index');
            $table->index(['status', 'requested_at'], 'plan_change_requests_status_index');
            $table->foreign(['from_plan_id', 'from_plan_version'])->references(['plan_id', 'number'])->on('subscriptions.plan_versions');
            $table->foreign(['plan_id', 'plan_version'])->references(['plan_id', 'number'])->on('subscriptions.plan_versions');
        });

        DB::statement("ALTER TABLE subscriptions.plan_change_requests ADD CONSTRAINT plan_change_requests_status_check CHECK (status IN ('open', 'confirmed', 'rejected', 'replaced'))");
        DB::statement("ALTER TABLE subscriptions.plan_change_requests ADD CONSTRAINT plan_change_requests_decided_check CHECK (
            (status = 'open') = (decided_at IS NULL) AND (status = 'rejected') = (rejection_reason IS NOT NULL))");
        DB::statement('ALTER TABLE subscriptions.plan_change_requests ADD CONSTRAINT plan_change_requests_plan_check CHECK (plan_id <> from_plan_id AND price_cents >= 0 AND exam_storage_bytes >= 0)');
        DB::statement("ALTER TABLE subscriptions.plan_change_requests ADD CONSTRAINT plan_change_requests_period_check CHECK (billing_period IN ('monthly', 'yearly'))");
        DB::statement("CREATE UNIQUE INDEX plan_change_requests_open_unique ON subscriptions.plan_change_requests (clinic_id) WHERE status = 'open'");

        DB::statement('ALTER TABLE subscriptions.plan_change_requests ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE subscriptions.plan_change_requests FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON subscriptions.plan_change_requests
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('CREATE POLICY owner_lookup ON subscriptions.plan_change_requests FOR SELECT TO CURRENT_USER USING (true)');

        DB::statement('GRANT SELECT (request_id, clinic_id, from_plan_id, from_plan_version, plan_id, plan_version, plan_name, price_cents, billing_period,
            exam_storage_bytes, requested_by, requested_at, status, decided_at, version), INSERT, UPDATE (status, decided_at, version)
            ON subscriptions.plan_change_requests TO odonto_app');
        DB::statement('GRANT SELECT, UPDATE (status, decided_at, rejection_reason, version) ON subscriptions.plan_change_requests TO odonto_backoffice');

        DB::statement('CREATE OR REPLACE VIEW subscriptions.backoffice_plan_changes WITH (security_barrier) AS
            SELECT r.request_id, r.clinic_id, r.status, r.requested_at, r.decided_at, r.rejection_reason, r.exam_storage_bytes,
                   f.name AS from_plan_name, r.from_plan_version, fv.price_cents AS from_price_cents, fv.billing_period AS from_billing_period,
                   fv.max_professionals AS from_max_professionals, fv.max_users AS from_max_users, fv.max_exam_storage_gb AS from_max_exam_storage_gb,
                   r.plan_name, r.plan_version, r.price_cents, r.billing_period, p.active AS plan_active,
                   v.max_professionals, v.max_users, v.max_exam_storage_gb
              FROM subscriptions.plan_change_requests r
              JOIN subscriptions.plans f ON f.plan_id = r.from_plan_id
              JOIN subscriptions.plan_versions fv ON fv.plan_id = r.from_plan_id AND fv.number = r.from_plan_version
              JOIN subscriptions.plans p ON p.plan_id = r.plan_id
              JOIN subscriptions.plan_versions v ON v.plan_id = r.plan_id AND v.number = r.plan_version');
        DB::statement('REVOKE ALL ON subscriptions.backoffice_plan_changes FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.backoffice_plan_changes TO odonto_backoffice');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS subscriptions.backoffice_plan_changes');
        Schema::dropIfExists('subscriptions.plan_change_requests');
        DB::statement('DROP VIEW IF EXISTS subscriptions.site_plans');
        DB::statement('CREATE VIEW subscriptions.site_plans WITH (security_barrier) AS
            SELECT p.plan_id, p.name, p.description, v.price_cents, v.billing_period,
                   v.max_professionals, v.max_users, v.max_exam_storage_gb
              FROM subscriptions.plans p
              JOIN subscriptions.plan_versions v ON v.plan_id = p.plan_id AND v.number = p.current_version
             WHERE p.active AND p.visible_on_site');
        DB::statement('REVOKE ALL ON subscriptions.site_plans FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.site_plans TO odonto_app');
    }
};
