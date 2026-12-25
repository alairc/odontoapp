<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The patient's insurance (RN-PAC-008, D-046, D-086): the price table of the
 * Catalog, or none for a Particular patient, and the card number, up to 30
 * characters, only with a table. price_table_id is a table of the Catalog: no
 * FK between schemas (rule 1); the Catalog asks Patients before removing one
 * (RN-CAT-014).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients.patients', function (Blueprint $table): void {
            $table->uuid('price_table_id')->nullable();
            $table->text('insurance_card')->nullable();
            $table->index(['clinic_id', 'price_table_id'], 'patients_price_table_index');
        });

        DB::statement('ALTER TABLE patients.patients ADD CONSTRAINT patients_insurance_card_check CHECK (insurance_card IS NULL OR (price_table_id IS NOT NULL AND char_length(insurance_card) BETWEEN 1 AND 30))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE patients.patients DROP CONSTRAINT patients_insurance_card_check');

        Schema::table('patients.patients', function (Blueprint $table): void {
            $table->dropIndex('patients_price_table_index');
            $table->dropColumn(['price_table_id', 'insurance_card']);
        });
    }
};
