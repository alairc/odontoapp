<?php

declare(strict_types=1);

/*
| Password hashing (RN-IAM-012, T-071): Argon2id. Bcrypt would cut passwords at
| 72 bytes; Argon2id has no such limit. Tests lower the cost through ARGON_*.
*/

return [

    'driver' => 'argon2id',

    'bcrypt' => [
        'rounds' => (int) env('BCRYPT_ROUNDS', 12),
        'verify' => true,
        'limit' => null,
    ],

    'argon' => [
        'memory' => (int) env('ARGON_MEMORY', 65536),
        'threads' => (int) env('ARGON_THREADS', 1),
        'time' => (int) env('ARGON_TIME', 4),
        'verify' => true,
    ],

    'rehash_on_login' => false,

];
