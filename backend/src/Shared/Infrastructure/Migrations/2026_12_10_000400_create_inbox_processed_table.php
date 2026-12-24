<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Inbox of the consumers (ADR-0001 §5, rule 6): one row per consumer and event
 * already processed. The primary key is what makes a repeated delivery a no-op
 * (InboxGuard). Rows belong to the event's clinic: clinic_id + tenant_isolation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared.inbox_processed', function (Blueprint $table): void {
            $table->text('consumer');
            $table->uuid('event_id');
            $table->uuid('clinic_id');
            $table->timestampTz('processed_at', 6);
            $table->primary(['consumer', 'event_id']);
            $table->index('clinic_id');
        });

        DB::statement('ALTER TABLE shared.inbox_processed ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE shared.inbox_processed FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON shared.inbox_processed
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT ON shared.inbox_processed TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('shared.inbox_processed');
    }
};
