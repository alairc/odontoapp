<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Every login attempt to the backoffice, with the IP (RN-BKO-006): the e-mail
 * as typed, and the operator when the e-mail is one. Append only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('backoffice.login_attempts', function (Blueprint $table): void {
            $table->uuid('attempt_id')->primary();
            $table->text('email');
            $table->uuid('operator_id')->nullable();
            $table->ipAddress('ip');
            $table->text('outcome');
            $table->timestampTz('attempted_at', 6);
            $table->foreign('operator_id')->references('operator_id')->on('backoffice.operators');
            $table->index(['operator_id', 'attempted_at'], 'login_attempts_operator_index');
        });

        DB::statement("ALTER TABLE backoffice.login_attempts ADD CONSTRAINT login_attempts_outcome_check CHECK (outcome IN ('password_invalid', 'locked', 'disabled', 'password_accepted', 'code_invalid', 'succeeded'))");

        DB::statement('GRANT SELECT, INSERT ON backoffice.login_attempts TO odonto_backoffice');
    }

    public function down(): void
    {
        Schema::dropIfExists('backoffice.login_attempts');
    }
};
