<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Test-only tables (phase 1 has no business module). Schema "testing" is not in
 * the search_path, so migrate:fresh does not drop it: up() recreates the tables.
 * No clinic_id here: RLS is proven on the shared tables (and on its own example
 * in step 7), not on these.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS testing');
        DB::statement('GRANT USAGE ON SCHEMA testing TO odonto_app');

        // Stands for an aggregate saved in the same transaction as its events.
        DB::statement('DROP TABLE IF EXISTS testing.records');
        DB::statement('CREATE TABLE testing.records (id uuid PRIMARY KEY, label text NOT NULL)');
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON testing.records TO odonto_app');

        // Side effect of a consumer that is NOT idempotent by itself (it adds).
        DB::statement('DROP TABLE IF EXISTS testing.consumer_effects');
        DB::statement('CREATE TABLE testing.consumer_effects (counter text PRIMARY KEY, total bigint NOT NULL)');
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON testing.consumer_effects TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS testing.consumer_effects');
        DB::statement('DROP TABLE IF EXISTS testing.records');
    }
};
