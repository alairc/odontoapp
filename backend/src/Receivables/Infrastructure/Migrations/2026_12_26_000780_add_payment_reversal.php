<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Payments and installments change (TP-3): a payment is reversed with who,
 * when and why, and stays (RN-FIN-014); an installment changes its due date,
 * expected method (RN-FIN-007) and invoice mark (RN-FIN-012). The
 * application gets UPDATE, never DELETE.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receivables.payments', function (Blueprint $table): void {
            $table->uuid('reversed_by')->nullable();
            $table->timestampTz('reversed_at')->nullable();
            $table->text('reversal_reason')->nullable();
        });

        DB::statement('ALTER TABLE receivables.payments ADD CONSTRAINT payments_reversal_check CHECK (
            (reversed_by IS NULL AND reversed_at IS NULL AND reversal_reason IS NULL)
            OR (reversed_by IS NOT NULL AND reversed_at IS NOT NULL AND reversal_reason IS NOT NULL AND length(btrim(reversal_reason)) BETWEEN 1 AND 500)
        )');

        DB::statement('GRANT UPDATE ON receivables.plan_accounts TO odonto_app');
        DB::statement('GRANT UPDATE ON receivables.installments TO odonto_app');
        DB::statement('GRANT UPDATE ON receivables.payments TO odonto_app');
    }

    public function down(): void
    {
        DB::statement('REVOKE UPDATE ON receivables.payments FROM odonto_app');
        DB::statement('REVOKE UPDATE ON receivables.installments FROM odonto_app');
        DB::statement('REVOKE UPDATE ON receivables.plan_accounts FROM odonto_app');
        DB::statement('ALTER TABLE receivables.payments DROP CONSTRAINT payments_reversal_check');

        Schema::table('receivables.payments', function (Blueprint $table): void {
            $table->dropColumn(['reversed_by', 'reversed_at', 'reversal_reason']);
        });
    }
};
