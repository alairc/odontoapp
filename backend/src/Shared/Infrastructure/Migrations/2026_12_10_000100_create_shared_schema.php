<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Schema of the shared kernel (ADR-0001 §2): only technical, cross-cutting tables
 * (outbox, inbox, audit, failed jobs). Owned by odonto_migrator; each table grants
 * the least each database role needs (ADR-0004 §4).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS shared');
        DB::statement('REVOKE ALL ON SCHEMA shared FROM PUBLIC');
        DB::statement('GRANT USAGE ON SCHEMA shared TO odonto_app, odonto_system');
    }

    public function down(): void
    {
        DB::statement('DROP SCHEMA IF EXISTS shared');
    }
};
