<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Operators of the backoffice (PRD-008 §2, ADR-0016 §1). Not a table of an
 * account: no clinic_id, no RLS; only odonto_backoffice reaches it.
 *
 * - totp_secret is encrypted with BACKOFFICE_TOTP_KEY (RN-BKO-015).
 * - last_totp_step is the anti-replay of RN-BKO-013.
 * - recovery_code_hashes holds only SHA-256 of the unused codes (RN-BKO-012).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backoffice.operators', function (Blueprint $table): void {
            $table->uuid('operator_id')->primary();
            $table->text('name');
            $table->text('status');
            $table->text('password_hash');
            $table->boolean('must_change_password');
            $table->text('totp_secret')->nullable();
            $table->timestampTz('totp_confirmed_at', 6)->nullable();
            $table->bigInteger('last_totp_step')->nullable();
            $table->integer('failed_attempts');
            $table->timestampTz('locked_until', 6)->nullable();
            $table->timestampTz('last_second_factor_at', 6)->nullable();
            $table->integer('version');
            $table->timestampTz('created_at', 6);
            $table->timestampTz('updated_at', 6);
        });

        DB::statement('ALTER TABLE backoffice.operators ADD COLUMN email citext NOT NULL');
        DB::statement("ALTER TABLE backoffice.operators ADD COLUMN recovery_code_hashes text[] NOT NULL DEFAULT '{}'");
        DB::statement('CREATE UNIQUE INDEX operators_email_unique ON backoffice.operators (email)');

        DB::statement("ALTER TABLE backoffice.operators ADD CONSTRAINT operators_status_check CHECK (status IN ('active', 'disabled'))");
        DB::statement('ALTER TABLE backoffice.operators ADD CONSTRAINT operators_failed_attempts_check CHECK (failed_attempts BETWEEN 0 AND 4)');
        DB::statement('ALTER TABLE backoffice.operators ADD CONSTRAINT operators_totp_check CHECK (totp_confirmed_at IS NULL OR totp_secret IS NOT NULL)');
        DB::statement('ALTER TABLE backoffice.operators ADD CONSTRAINT operators_recovery_codes_check CHECK (cardinality(recovery_code_hashes) <= 10)');
        DB::statement('ALTER TABLE backoffice.operators ADD CONSTRAINT operators_version_check CHECK (version >= 1)');

        DB::statement('GRANT SELECT, INSERT, UPDATE ON backoffice.operators TO odonto_backoffice');
    }

    public function down(): void
    {
        Schema::dropIfExists('backoffice.operators');
    }
};
