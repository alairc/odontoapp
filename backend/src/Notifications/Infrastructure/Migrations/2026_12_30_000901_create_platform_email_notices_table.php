<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The notices to people without an account (ADR-0012 §9): the sign-ups of the
 * site (RN-ASS-024, RN-ASS-032). Like email_notices, without clinic_id: the
 * application and the backoffice only insert, and odonto_system sends and deletes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications.platform_email_notices', function (Blueprint $table): void {
            $table->uuid('notice_id')->primary();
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
            $table->unique('dedupe_key', 'platform_email_notices_key_unique');
            $table->index('created_at', 'platform_email_notices_created_index');
        });

        DB::statement("ALTER TABLE notifications.platform_email_notices ADD CONSTRAINT platform_email_notices_status_check CHECK (status IN ('pending', 'sent', 'failed'))");
        DB::statement('ALTER TABLE notifications.platform_email_notices ADD CONSTRAINT platform_email_notices_attempts_check CHECK (attempts BETWEEN 0 AND 5)');
        DB::statement("ALTER TABLE notifications.platform_email_notices ADD CONSTRAINT platform_email_notices_content_check CHECK (
            CASE WHEN status = 'pending'
                 THEN num_nulls(recipient_name, subject, body, next_attempt_at) = 0 AND finished_at IS NULL
                 ELSE num_nonnulls(recipient_name, subject, body, next_attempt_at) = 0 AND finished_at IS NOT NULL
            END)");
        DB::statement("CREATE INDEX platform_email_notices_due_index ON notifications.platform_email_notices (next_attempt_at, notice_id) WHERE status = 'pending'");

        DB::statement('GRANT INSERT ON notifications.platform_email_notices TO odonto_app, odonto_backoffice');
        DB::statement('GRANT SELECT, UPDATE, DELETE ON notifications.platform_email_notices TO odonto_system');
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications.platform_email_notices');
    }
};
