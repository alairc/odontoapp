<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Test-only tables (phase 1 has no business module). Schema "testing" is not in
 * the search_path, so migrate:fresh does not drop it: up() recreates the tables.
 * records and consumer_effects have no clinic_id; tenant_records is the example
 * of an account table (ADR-0004), with RLS in this same migration (rule 8).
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

        // Example account table: what every module table with clinic_id must look like.
        DB::statement('DROP TABLE IF EXISTS testing.tenant_records');
        DB::statement('CREATE TABLE testing.tenant_records (id uuid PRIMARY KEY, clinic_id uuid NOT NULL, label text NOT NULL)');
        DB::statement('CREATE INDEX tenant_records_clinic_id_index ON testing.tenant_records (clinic_id)');
        DB::statement('ALTER TABLE testing.tenant_records ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE testing.tenant_records FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON testing.tenant_records
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON testing.tenant_records TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS testing.tenant_records');
        DB::statement('DROP TABLE IF EXISTS testing.consumer_effects');
        DB::statement('DROP TABLE IF EXISTS testing.records');
    }
};
