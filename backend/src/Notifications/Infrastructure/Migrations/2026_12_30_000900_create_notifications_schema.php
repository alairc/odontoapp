<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Schema of the Notifications module (ADR-0012): the e-mail notices, which are
 * their own queue. The application and the backoffice only insert, inside the
 * account's tenant; odonto_system (config/system-jobs.php) reads, marks and
 * deletes. The name, subject and text exist only while the notice waits (RN-NOT-005).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS notifications');
        DB::statement('REVOKE ALL ON SCHEMA notifications FROM PUBLIC');
        DB::statement('GRANT USAGE ON SCHEMA notifications TO odonto_app, odonto_backoffice, odonto_system');

        Schema::create('notifications.email_notices', function (Blueprint $table): void {
            $table->uuid('notice_id')->primary();
            $table->uuid('clinic_id');
            $table->text('type');
            $table->text('dedupe_key');
            $table->text('recipient_email');
            $table->text('recipient_name')->nullable();
            $table->text('subject')->nullable();
            $table->text('body')->nullable();
            $table->text('status');
            $table->integer('attempts');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('next_attempt_at', 6)->nullable();
            $table->timestampTz('finished_at', 6)->nullable();
            $table->unique(['clinic_id', 'dedupe_key'], 'email_notices_key_unique');
            $table->index('created_at', 'email_notices_created_index');
        });

        DB::statement("ALTER TABLE notifications.email_notices ADD CONSTRAINT email_notices_status_check CHECK (status IN ('pending', 'sent', 'failed'))");
        DB::statement('ALTER TABLE notifications.email_notices ADD CONSTRAINT email_notices_attempts_check CHECK (attempts BETWEEN 0 AND 5)');
        DB::statement("ALTER TABLE notifications.email_notices ADD CONSTRAINT email_notices_content_check CHECK (
            CASE WHEN status = 'pending'
                 THEN num_nulls(recipient_name, subject, body, next_attempt_at) = 0 AND finished_at IS NULL
                 ELSE num_nonnulls(recipient_name, subject, body, next_attempt_at) = 0 AND finished_at IS NOT NULL
            END)");
        DB::statement("CREATE INDEX email_notices_due_index ON notifications.email_notices (next_attempt_at, notice_id) WHERE status = 'pending'");

        DB::statement('ALTER TABLE notifications.email_notices ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE notifications.email_notices FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON notifications.email_notices
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT INSERT ON notifications.email_notices TO odonto_app, odonto_backoffice');
        DB::statement('GRANT SELECT, UPDATE, DELETE ON notifications.email_notices TO odonto_system');
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications.email_notices');
        DB::statement('DROP SCHEMA IF EXISTS notifications');
    }
};
