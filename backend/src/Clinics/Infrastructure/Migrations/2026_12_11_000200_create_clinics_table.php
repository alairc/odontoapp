<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The accounts (RN-IAM-002). clinic_id is the primary key and the tenant of the
 * row itself, with tenant_isolation as every account table (rule 8).
 *
 * The document (CNPJ/CPF) is unique across accounts (RN-ASS-022): this is the
 * registry of tenants, so the index cannot include clinic_id (T-061).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinics.clinics', function (Blueprint $table): void {
            $table->uuid('clinic_id')->primary();
            $table->text('contractor_type');
            $table->text('legal_name');
            $table->text('document');
            $table->text('municipal_registration')->nullable();
            $table->text('trade_name');
            $table->text('commercial_phone');
            $table->text('invoice_email');
            $table->text('time_zone');

            foreach (['fiscal', 'commercial'] as $kind) {
                $table->text("{$kind}_cep");
                $table->text("{$kind}_street");
                $table->text("{$kind}_number");
                $table->text("{$kind}_complement")->nullable();
                $table->text("{$kind}_district");
                $table->text("{$kind}_city");
                $table->text("{$kind}_state");
            }

            $table->integer('version');
            $table->timestampTz('registered_at', 6);
            $table->timestampTz('updated_at', 6);
            $table->unique('document', 'clinics_document_unique');
        });

        DB::statement("ALTER TABLE clinics.clinics ADD CONSTRAINT clinics_contractor_type_check CHECK (contractor_type IN ('company', 'individual'))");
        DB::statement("ALTER TABLE clinics.clinics ADD CONSTRAINT clinics_document_check CHECK (
            (contractor_type = 'company' AND document ~ '^[0-9A-Z]{12}[0-9]{2}$' AND municipal_registration IS NOT NULL)
            OR (contractor_type = 'individual' AND document ~ '^[0-9]{11}$'))");
        DB::statement('ALTER TABLE clinics.clinics ADD CONSTRAINT clinics_version_check CHECK (version >= 1)');

        DB::statement('ALTER TABLE clinics.clinics ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE clinics.clinics FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON clinics.clinics
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, UPDATE ON clinics.clinics TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('clinics.clinics');
    }
};
