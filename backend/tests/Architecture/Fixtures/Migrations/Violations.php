<?php

/*
 * Fixture: a migration of the Scheduling module (schema "scheduling") that breaks
 * the data rules of ADR-0001 §4. Never executed; only tokenized by the self-test.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table): void { // ✗ qualify
            $table->id(); // ✗ columns
            $table->decimal('price', 10, 2); // ✗ columns
            $table->float('discount'); // ✗ columns
            $table->timestamp('starts_at'); // ✗ columns
            $table->timestamps(); // ✗ columns
            $table->enum('status', ['scheduled', 'done']); // ✗ columns
            $table->foreignId('agenda_id')->constrained(); // ✗ columns
            $table->foreignUuid('patient_id')->references('id')->on('patients.patients'); // ✗ schema qualify
        });

        DB::statement('create table scheduling.slots (id bigserial, at timestamp, price numeric(10,2))'); // ✗ columns
        DB::statement('alter table scheduling.slots add column total double precision'); // ✗ columns
        DB::statement('create table scheduling.blocks (id uuid default gen_random_uuid())'); // ✗ columns
        DB::table('shared.outbox_messages')->delete(); // ✗ schema qualify
    }
};
