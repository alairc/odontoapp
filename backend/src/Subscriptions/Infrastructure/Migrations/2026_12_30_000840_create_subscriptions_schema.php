<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Schema of the Subscriptions module (ADR-0013). The backoffice manages it, on
 * its own role; the application of the clinics reads only what each object grants.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS subscriptions');
        DB::statement('REVOKE ALL ON SCHEMA subscriptions FROM PUBLIC');
        DB::statement('GRANT USAGE ON SCHEMA subscriptions TO odonto_app, odonto_backoffice');
    }

    public function down(): void
    {
        DB::statement('DROP SCHEMA IF EXISTS subscriptions');
    }
};
