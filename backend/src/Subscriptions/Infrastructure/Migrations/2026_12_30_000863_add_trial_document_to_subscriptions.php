<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * RN-ASS-041: a CPF or CNPJ has one trial, even when its account later changes
 * document or ends. The subscription keeps the document that had the trial;
 * null when the account started without one. Only the backoffice, which starts
 * the subscriptions, asks across accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE subscriptions.subscriptions ADD COLUMN trial_document text');
        DB::statement('CREATE INDEX subscriptions_trial_document_index ON subscriptions.subscriptions (trial_document)');

        DB::statement('CREATE OR REPLACE VIEW subscriptions.backoffice_trial_documents WITH (security_barrier) AS
            SELECT s.clinic_id, s.trial_document FROM subscriptions.subscriptions s WHERE s.trial_document IS NOT NULL');
        DB::statement('REVOKE ALL ON subscriptions.backoffice_trial_documents FROM PUBLIC');
        DB::statement('GRANT SELECT ON subscriptions.backoffice_trial_documents TO odonto_backoffice');
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS subscriptions.backoffice_trial_documents');
        DB::statement('ALTER TABLE subscriptions.subscriptions DROP COLUMN trial_document');
    }
};
