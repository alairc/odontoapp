<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The sign-ups of the site (RN-ASS-020 to RN-ASS-034). There is no account yet,
 * so no clinic_id nor RLS (ADR-0013 §8); account_id is only the result of an approval.
 *
 * - odonto_app, which serves the site, never lists nor reads them: it inserts,
 *   reads one not confirmed by its ID (find_unconfirmed_signup) and learns
 *   whether a document or an e-mail is taken, yes or no (signup_taken);
 * - in analysis, a document and an e-mail appear once: the unique indexes hold
 *   even for two confirmations at the same time;
 * - 90 days after a refusal, only status, dates, operator and reason stay (RN-ASS-032).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions.signups', function (Blueprint $table): void {
            $table->uuid('signup_id')->primary();
            $table->uuid('plan_id');
            $table->text('status');
            $table->text('document')->nullable();
            $table->jsonb('clinic')->nullable();
            $table->text('titular_name')->nullable();
            $table->text('titular_email')->nullable();
            $table->text('titular_mobile')->nullable();
            $table->text('terms_version');
            $table->text('privacy_version');
            $table->timestampTz('terms_accepted_at', 6);
            $table->text('terms_accepted_ip')->nullable();
            $table->text('link_token_hash');
            $table->timestampTz('link_expires_at', 6);
            $table->timestampTz('requested_at', 6);
            $table->timestampTz('confirmed_at', 6)->nullable();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->uuid('decided_by')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->uuid('account_id')->nullable();
            $table->integer('version');
            $table->timestampTz('updated_at', 6);
            $table->index(['status', 'confirmed_at'], 'signups_status_index');
            $table->foreign('plan_id')->references('plan_id')->on('subscriptions.plans');
        });

        DB::statement("ALTER TABLE subscriptions.signups ADD CONSTRAINT signups_status_check CHECK (status IN ('unconfirmed', 'pending', 'approved', 'rejected', 'expired'))");
        DB::statement("ALTER TABLE subscriptions.signups ADD CONSTRAINT signups_confirmed_check CHECK ((status = 'unconfirmed') = (confirmed_at IS NULL))");
        DB::statement("ALTER TABLE subscriptions.signups ADD CONSTRAINT signups_decided_check CHECK ((status IN ('approved', 'rejected', 'expired')) = (decided_at IS NOT NULL)
            AND (status IN ('approved', 'rejected')) = (decided_by IS NOT NULL)
            AND (status = 'rejected') = (rejection_reason IS NOT NULL)
            AND (status = 'approved') = (account_id IS NOT NULL))");
        DB::statement("ALTER TABLE subscriptions.signups ADD CONSTRAINT signups_data_check CHECK (
            num_nulls(document, clinic, titular_name, titular_email, titular_mobile, terms_accepted_ip) = 0
            OR (status IN ('rejected', 'expired') AND num_nonnulls(document, clinic, titular_name, titular_email, titular_mobile, terms_accepted_ip) = 0))");
        DB::statement("CREATE UNIQUE INDEX signups_pending_document_unique ON subscriptions.signups (document) WHERE status = 'pending'");
        DB::statement("CREATE UNIQUE INDEX signups_pending_email_unique ON subscriptions.signups (titular_email) WHERE status = 'pending'");

        DB::statement('GRANT INSERT ON subscriptions.signups TO odonto_app');
        DB::statement('GRANT SELECT (signup_id, status, version) ON subscriptions.signups TO odonto_app');
        DB::statement('GRANT UPDATE (status, link_token_hash, link_expires_at, confirmed_at, version, updated_at) ON subscriptions.signups TO odonto_app');
        DB::statement('GRANT SELECT, UPDATE, DELETE ON subscriptions.signups TO odonto_backoffice');

        DB::statement("CREATE OR REPLACE FUNCTION subscriptions.find_unconfirmed_signup(p_signup_id uuid)
            RETURNS SETOF subscriptions.signups
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS $$
                SELECT s.* FROM subscriptions.signups s WHERE s.signup_id = p_signup_id AND s.status = 'unconfirmed'
            $$");
        DB::statement("CREATE OR REPLACE FUNCTION subscriptions.signup_taken(p_document text, p_email text)
            RETURNS boolean
            LANGUAGE sql STABLE SECURITY DEFINER
            SET search_path = pg_catalog, pg_temp
            AS $$
                SELECT EXISTS (SELECT 1 FROM subscriptions.signups s WHERE s.status = 'pending' AND (s.document = p_document OR s.titular_email = p_email))
            $$");
        DB::statement('REVOKE ALL ON FUNCTION subscriptions.find_unconfirmed_signup(uuid), subscriptions.signup_taken(text, text) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION subscriptions.find_unconfirmed_signup(uuid), subscriptions.signup_taken(text, text) TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS subscriptions.find_unconfirmed_signup(uuid), subscriptions.signup_taken(text, text)');
        Schema::dropIfExists('subscriptions.signups');
    }
};
