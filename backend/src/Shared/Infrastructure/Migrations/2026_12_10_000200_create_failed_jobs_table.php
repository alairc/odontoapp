<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Failed queue jobs (driver "database-uuids", config/queue.php). The job UUID is
 * the key: no database-generated ID (ADR-0001 §4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared.failed_jobs', function (Blueprint $table): void {
            $table->uuid('uuid')->primary();
            $table->text('connection');
            $table->text('queue');
            $table->text('payload');
            $table->text('exception');
            $table->timestampTz('failed_at');
            $table->index('failed_at');
        });

        // Workers log failures; queue:retry and queue:forget read and delete them.
        DB::statement('GRANT SELECT, INSERT, DELETE ON shared.failed_jobs TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('shared.failed_jobs');
    }
};
