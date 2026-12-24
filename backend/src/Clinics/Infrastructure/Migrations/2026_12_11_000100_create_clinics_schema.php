<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Schema of the Clinics module (ADR-0001 §2). The backoffice grant
 * (odonto_backoffice) comes with the backoffice base (ADR-0016, phase 2).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS clinics');
        DB::statement('REVOKE ALL ON SCHEMA clinics FROM PUBLIC');
        DB::statement('GRANT USAGE ON SCHEMA clinics TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP SCHEMA IF EXISTS clinics');
    }
};
