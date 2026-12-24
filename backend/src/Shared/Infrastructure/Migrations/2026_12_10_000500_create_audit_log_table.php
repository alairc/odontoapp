<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Audit trail of each clinic (ADR-0001 §6). Append-only for the application:
 * odonto_app may insert and read, never update or delete. clinic_id +
 * tenant_isolation as every account table (rule 8).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared.audit_log', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('actor_id')->nullable();
            $table->text('action');
            $table->text('subject_type');
            $table->uuid('subject_id')->nullable();
            $table->jsonb('metadata');
            $table->text('correlation_id')->nullable();
            $table->timestampTz('occurred_at', 6);
            $table->index(['clinic_id', 'occurred_at']);
            $table->index(['clinic_id', 'subject_type', 'subject_id']);
        });

        DB::statement('ALTER TABLE shared.audit_log ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE shared.audit_log FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON shared.audit_log
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT ON shared.audit_log TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('shared.audit_log');
    }
};
