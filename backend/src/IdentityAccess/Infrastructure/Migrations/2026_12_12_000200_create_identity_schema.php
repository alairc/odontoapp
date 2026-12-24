<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Schema of the IdentityAccess module (ADR-0001 §2). The backoffice grant on its
 * non-sensitive columns (odonto_backoffice, ADR-0004 §4) comes with the
 * backoffice base (delivery 4).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS identity');
        DB::statement('REVOKE ALL ON SCHEMA identity FROM PUBLIC');
        DB::statement('GRANT USAGE ON SCHEMA identity TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP SCHEMA IF EXISTS identity');
    }
};
