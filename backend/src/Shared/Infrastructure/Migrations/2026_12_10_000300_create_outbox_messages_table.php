<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Transactional outbox (ADR-0001 §5, rule 6). The application writes here in the
 * aggregate's transaction; the OutboxRelay (odonto_system, config/system-jobs.php)
 * sends the rows to the queue.
 *
 * Each message belongs to a clinic, so the table has clinic_id and the
 * tenant_isolation policy (rule 8). nullif(): after the TenantContext is cleared,
 * app.clinic_id is '' (not NULL), and that must match no row instead of failing
 * the uuid cast.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared.outbox_messages', function (Blueprint $table): void {
            $table->uuid('event_id')->primary();
            $table->text('event_name');
            $table->uuid('clinic_id');
            $table->text('time_zone');
            $table->jsonb('payload');
            $table->text('correlation_id')->nullable();
            $table->timestampTz('occurred_at', 6);
            $table->timestampTz('recorded_at', 6);
            $table->timestampTz('published_at', 6)->nullable();
            $table->index(['clinic_id', 'recorded_at']);
        });

        DB::statement("ALTER TABLE shared.outbox_messages ADD CONSTRAINT outbox_messages_event_name_check CHECK (event_name ~ '^[a-z][a-z_]*\\.[a-z][a-z0-9_]*\\.v[1-9][0-9]*$')");
        DB::statement('CREATE INDEX outbox_messages_pending_index ON shared.outbox_messages (recorded_at, event_id) WHERE published_at IS NULL');

        DB::statement('ALTER TABLE shared.outbox_messages ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE shared.outbox_messages FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON shared.outbox_messages
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        // The application writes (and reads its own clinic's rows); the relay reads and marks every clinic's.
        DB::statement('GRANT SELECT, INSERT ON shared.outbox_messages TO odonto_app');
        DB::statement('GRANT SELECT, UPDATE ON shared.outbox_messages TO odonto_system');
    }

    public function down(): void
    {
        Schema::dropIfExists('shared.outbox_messages');
    }
};
