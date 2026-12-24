<?php

/*
 * Fixture: code that looks close to the security rules but follows them. The
 * self-test expects no violation here (no false positives).
 */

// Bindings, constant SQL and class constants are fine.
DB::select('select * from patients.patients where id = ?', [$id]);
DB::statement('alter table '.self::TABLE.' enable row level security');
DB::unprepared(<<<'SQL'
    create schema if not exists scheduling
    SQL);
$query->whereRaw('lower(name) = lower(?)', [$name]);
$query->select($columns)->where('id', $id)->update(['name' => $name]);
$query->insert(['id' => $id]);

// Calls with the same names that are not the forbidden ones.
$this->auditTrail->record('login', $userId);
$mock->shouldReceive('save')->once();
$guard->check();
Storage::disk('local')->put('exam.pdf', $data);
$object->env('APP_SECRET');
$sentry->setUser(['id' => $userId]);

// Names inside strings and comments are not calls: env('X'), public_path(), dd().
$text = "env('X') public_path() dd()";

// A secret read with an empty default.
$config = ['password' => (string) $settings->get('DB_PASSWORD', '')];

// Other connections, and the name only inside a longer text.
DB::connection('pgsql')->table('patients.patients')->get();
$note = 'never use pgsql_system here';
