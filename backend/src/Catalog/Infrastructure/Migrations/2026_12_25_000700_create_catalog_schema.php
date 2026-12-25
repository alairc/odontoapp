<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* Schema of the Catalog module (ADR-0001 §2). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS catalog');
        DB::statement('REVOKE ALL ON SCHEMA catalog FROM PUBLIC');
        DB::statement('GRANT USAGE ON SCHEMA catalog TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP SCHEMA IF EXISTS catalog');
    }
};
