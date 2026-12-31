<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The plans of the platform and their versions (RN-ASS-001 to RN-ASS-006). They
 * belong to no account, so they have no clinic_id nor RLS (ADR-0013 §8).
 *
 * - price, period and limits live in the version, which is never changed nor
 *   deleted: what an account hired stays as it was (RN-ASS-005);
 * - a plan is never deleted, only deactivated (RN-ASS-006): no role has DELETE;
 * - odonto_app has no grant on the tables; the site reads site_plans, only the
 *   active and visible ones (RN-ASS-003).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions.plans', function (Blueprint $table): void {
            $table->uuid('plan_id')->primary();
            $table->text('name');
            $table->text('description');
            $table->boolean('visible_on_site');
            $table->boolean('active');
            $table->integer('current_version');
            $table->integer('version');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
        });

        DB::statement('ALTER TABLE subscriptions.plans ADD CONSTRAINT plans_current_version_check CHECK (current_version >= 1)');
        DB::statement('ALTER TABLE subscriptions.plans ADD CONSTRAINT plans_version_check CHECK (version >= 1)');

        Schema::create('subscriptions.plan_versions', function (Blueprint $table): void {
            $table->uuid('plan_id');
            $table->integer('number');
            $table->bigInteger('price_cents');
            $table->text('billing_period');
            $table->integer('max_professionals')->nullable();
            $table->integer('max_users')->nullable();
            $table->integer('max_exam_storage_gb')->nullable();
            $table->timestampTz('created_at', 6);
            $table->primary(['plan_id', 'number']);
            $table->foreign('plan_id')->references('plan_id')->on('subscriptions.plans');
        });

        DB::statement('ALTER TABLE subscriptions.plan_versions ADD CONSTRAINT plan_versions_price_check CHECK (price_cents >= 0)');
        DB::statement("ALTER TABLE subscriptions.plan_versions ADD CONSTRAINT plan_versions_period_check CHECK (billing_period IN ('monthly', 'yearly'))");
        DB::statement('ALTER TABLE subscriptions.plan_versions ADD CONSTRAINT plan_versions_limits_check CHECK (max_professionals >= 1 AND max_users >= 1 AND max_exam_storage_gb >= 1)');

        DB::statement('GRANT SELECT, INSERT, UPDATE ON subscriptions.plans TO odonto_backoffice');
        DB::statement('GRANT SELECT, INSERT ON subscriptions.plan_versions TO odonto_backoffice');

        DB::statement('CREATE OR REPLACE VIEW subscriptions.site_plans WITH (security_barrier) AS
            SELECT p.plan_id, p.name, p.description, v.price_cents, v.billing_period,
                   v.max_professionals, v.max_users, v.max_exam_storage_gb
              FROM subscriptions.plans p
              JOIN subscriptions.plan_versions v ON v.plan_id = p.plan_id AND v.number = p.current_version
             WHERE p.active AND p.visible_on_site');
        DB::statement('REVOKE ALL ON subscriptions.site_plans FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.site_plans TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS subscriptions.site_plans');
        Schema::dropIfExists('subscriptions.plan_versions');
        Schema::dropIfExists('subscriptions.plans');
    }
};
