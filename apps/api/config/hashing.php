<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Hash Driver
    |--------------------------------------------------------------------------
    |
    | Mots de passe en argon2id (ADR-007a, paramètres par défaut Laravel).
    | Surchargeable via HASH_DRIVER (ex. bcrypt en test, cf. phpunit.xml).
    |
    */

    'driver' => env('HASH_DRIVER', 'argon2id'),

    /*
    |--------------------------------------------------------------------------
    | Bcrypt Options
    |--------------------------------------------------------------------------
    |
    | Repli si HASH_DRIVER=bcrypt. `verify` rejette les hashs hors options.
    |
    */

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => true,
        'limit' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Argon Options
    |--------------------------------------------------------------------------
    |
    | Valeurs par défaut Laravel (ADR-007a : suffisantes face aux GPU modernes).
    |
    */

    'argon' => [
        'memory' => 65536,
        'threads' => 1,
        'time' => 4,
        'verify' => true,
    ],

];
