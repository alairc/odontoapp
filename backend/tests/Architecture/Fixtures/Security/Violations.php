<?php

/*
 * Fixture: breaks the security rules on purpose. Never loaded nor executed; only
 * tokenized by the self-test (SourceScannerTest). Each violating line carries the
 * tag of the rule that must catch it.
 */

// S-01: session login outside IdentityAccess
Auth::loginUsingId(1); // ✗ S-01
auth()->login($user); // ✗ S-01
$guard->onceUsingId(1); // ✗ S-01
Auth::setUser($user); // ✗ S-01
Auth::once($credentials); // ✗ S-01
Illuminate\Support\Facades\Auth::attempt($credentials); // ✗ S-01

// S-03: raw SQL with values
DB::select("select * from patients.patients where id = $id"); // ✗ S-03
DB::statement('delete from patients.patients where id = '.$id); // ✗ S-03
$query->whereRaw(sprintf('name = %s', $name)); // ✗ S-03
DB::raw($expression); // ✗ S-03
$query->orderByRaw("{$column} desc"); // ✗ S-03
$connection->unprepared("drop table {$table}"); // ✗ S-03
DB::connection()->getPdo()->exec($sql); // ✗ S-03

// S-04: writing to public/
file_put_contents(public_path('files/exam.pdf'), $data); // ✗ S-04
Storage::disk('public')->put('exam.pdf', $data); // ✗ S-04
$file->storePublicly('exams'); // ✗ S-04
Storage::setVisibility('public'); // ✗ S-04

// S-05: environment outside config, secrets in code
$secret = env('APP_SECRET'); // ✗ S-05-env
$key = getenv('KEY'); // ✗ S-05-env
$value = $_ENV['VALUE']; // ✗ S-05-env
$aws = 'AKIAABCDEFGHIJKLMNOP'; // ✗ S-05-secret
$appKey = 'base64:Zm9vYmFyYmF6cXV4Zm9vYmFyYmF6cXV4Zm9vYmFyYmF6cXV4'; // ✗ S-05-secret
$config = ['password' => env('DB_PASSWORD', 'secret123')]; // ✗ S-05-env S-05-default
$config = ['password' => env('DB_PASSWORD', '')]; // ✗ S-05-env (empty default is fine for S-05-default)

// Debug forgotten
dd($patient); // ✗ debug
dump($patient); // ✗ debug
$query->dd(); // ✗ debug
exit(1); // ✗ debug

// ADR-0004: the cross-account connection outside config/system-jobs.php
DB::connection('pgsql_system')->table('patients.patients')->get(); // ✗ system-db
$connection = 'pgsql_system'; // ✗ system-db
