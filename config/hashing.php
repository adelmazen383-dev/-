<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Hash Driver
    |--------------------------------------------------------------------------
    |
    | Enforces Argon2id by default (OWASP recommended memory-hard password
    | hashing). Laravel transparently verifies existing legacy Bcrypt hashes
    | and automatically rehashes them to Argon2id on login or password reset.
    |
    */

    'driver' => env('HASH_DRIVER', 'argon2id'),

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => false,
        'limit'  => env('BCRYPT_LIMIT', null),
    ],

    'argon' => [
        'memory'  => (int) env('ARGON_MEMORY', 65536),
        'threads' => (int) env('ARGON_THREADS', 1),
        'time'    => (int) env('ARGON_TIME', 4),
        'verify'  => false,
    ],

    'rehash_on_login' => true,

];
