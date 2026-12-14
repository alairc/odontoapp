<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The backoffice runs the use cases of Clinics and IdentityAccess on its own
 * role (ADR-0016 §7, T-099). They publish events and audit inside the tenant
 * of the account, so odonto_backoffice may insert into the outbox and the
 * audit trail, and nothing else: no SELECT (those rows carry data of every
 * account), no UPDATE, no DELETE, no inbox, no failed jobs.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('GRANT USAGE ON SCHEMA shared TO odonto_backoffice');
        DB::statement('GRANT INSERT ON shared.outbox_messages, shared.audit_log TO odonto_backoffice');
    }

    public function down(): void
    {
        DB::statement('REVOKE INSERT ON shared.outbox_messages, shared.audit_log FROM odonto_backoffice');
        DB::statement('REVOKE USAGE ON SCHEMA shared FROM odonto_backoffice');
    }
};
