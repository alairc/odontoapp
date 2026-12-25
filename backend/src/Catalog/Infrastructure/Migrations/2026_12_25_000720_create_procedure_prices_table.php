<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The price of each procedure in each price table of the clinic, in cents
 * (RN-CAT-003, RN-CAT-004), with tenant_isolation (rule 8). No row means no
 * price, which is not R$ 0,00 (RN-CAT-015). Removing a table removes its
 * prices; a removed procedure keeps them, never read again (RN-CAT-016).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog.procedure_prices', function (Blueprint $table): void {
            $table->uuid('table_id');
            $table->uuid('procedure_id');
            $table->uuid('clinic_id');
            $table->bigInteger('price_cents');
            $table->primary(['table_id', 'procedure_id']);
            $table->index(['clinic_id', 'procedure_id'], 'procedure_prices_procedure_index');
            $table->foreign('table_id')->references('table_id')->on('catalog.price_tables')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE catalog.procedure_prices ADD CONSTRAINT procedure_prices_price_check CHECK (price_cents BETWEEN 0 AND 999999999)');

        DB::statement('ALTER TABLE catalog.procedure_prices ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE catalog.procedure_prices FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON catalog.procedure_prices
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON catalog.procedure_prices TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog.procedure_prices');
    }
};
