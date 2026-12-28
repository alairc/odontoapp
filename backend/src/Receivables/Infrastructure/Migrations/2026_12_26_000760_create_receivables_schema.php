<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* Schema of the Receivables module (ADR-0001 §2). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS receivables');
        DB::statement('REVOKE ALL ON SCHEMA receivables FROM PUBLIC');
        DB::statement('GRANT USAGE ON SCHEMA receivables TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP SCHEMA IF EXISTS receivables');
    }
};
