<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Schema of the Reporting module (ADR-0001 §2). It keeps only what is its own,
 * the saved filters (R-4); the numbers are read by contract (ADR-0018).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS reporting');
        DB::statement('REVOKE ALL ON SCHEMA reporting FROM PUBLIC');
        DB::statement('GRANT USAGE ON SCHEMA reporting TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP SCHEMA IF EXISTS reporting');
    }
};
