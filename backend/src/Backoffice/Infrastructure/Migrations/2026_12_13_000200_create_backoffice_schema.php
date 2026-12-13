<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Schema of the Backoffice module (ADR-0016). Only odonto_backoffice uses it:
 * the application role (odonto_app) has no privilege here, so the app of the
 * clinics cannot read operators nor the backoffice audit.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS backoffice');
        DB::statement('REVOKE ALL ON SCHEMA backoffice FROM PUBLIC');
        DB::statement('GRANT USAGE ON SCHEMA backoffice TO odonto_backoffice');
    }

    public function down(): void
    {
        DB::statement('DROP SCHEMA IF EXISTS backoffice');
    }
};
