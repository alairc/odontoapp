<?php

/*
 * Fixture: a migration of the Scheduling module (schema "scheduling") that follows
 * ADR-0001 §4 and ADR-0004. The self-test expects no violation here.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduling.appointments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clinic_id');
            $table->uuid('patient_id');
            $table->bigInteger('price_cents');
            $table->text('status');
            $table->time('opens_at');
            $table->timestampTz('starts_at');
            $table->timestampsTz();
            $table->foreignUuid('agenda_id')->references('id')->on('scheduling.agendas');
        });

        DB::statement("alter table scheduling.appointments add constraint appointments_status_check check (status in ('scheduled', 'done'))");
        DB::statement('alter table scheduling.appointments add column confirmed_at timestamptz, add column seen_at timestamp with time zone');
        DB::statement('alter table scheduling.appointments enable row level security');
        DB::statement(<<<'SQL'
            create policy tenant_isolation on scheduling.appointments
                using (clinic_id = current_setting('app.clinic_id', true)::uuid)
            SQL);
        DB::table('scheduling.appointments')->where('status', 'done')->delete();
    }
};
