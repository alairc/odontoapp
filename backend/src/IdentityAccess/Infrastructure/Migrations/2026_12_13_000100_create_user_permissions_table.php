<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Explicit grants (ADR-0015 §3), one row per user and key, with
 * tenant_isolation (rule 8). Restricting a user deletes rows; a new key of the
 * catalog comes with a migration that grants it to the existing users, unless
 * the ADR that introduces it says otherwise (RN-IAM-021).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity.user_permissions', function (Blueprint $table): void {
            $table->uuid('clinic_id');
            $table->uuid('user_id');
            $table->text('permission_key');
            $table->uuid('granted_by')->nullable();
            $table->timestampTz('granted_at', 6);
            $table->primary(['clinic_id', 'user_id', 'permission_key']);
            $table->foreign('user_id', 'user_permissions_user_fk')->references('user_id')->on('identity.users');
        });

        DB::statement("ALTER TABLE identity.user_permissions ADD CONSTRAINT user_permissions_key_check CHECK (permission_key ~ '^[a-z]+\\.[a-z]+(_[a-z]+)*$')");

        DB::statement('ALTER TABLE identity.user_permissions ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE identity.user_permissions FORCE ROW LEVEL SECURITY');
        DB::statement("CREATE POLICY tenant_isolation ON identity.user_permissions
            USING (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)
            WITH CHECK (clinic_id = nullif(current_setting('app.clinic_id', true), '')::uuid)");

        DB::statement('GRANT SELECT, INSERT, DELETE ON identity.user_permissions TO odonto_app');
    }

    public function down(): void
    {
        Schema::dropIfExists('identity.user_permissions');
    }
};
