<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | Clé de service des lectures SSR de confiance (#54). Vide désactive le
    | contournement du quota public ; une valeur de moins de 32 caractères est
    | traitée comme vide (cf. App\RateLimiting\SsrServiceKey). La même valeur
    | est posée côté web dans `API_SERVICE_KEY`, jamais préfixée
    | NEXT_PUBLIC_. `per_minute` est un plafond global anti-abus, pas un
    | budget produit ; `per_client_per_minute` borne chaque visiteur dont
    | l'IP est transmise par Next. `allowed_ips` restreint facultativement la
    | source de la clé (IP ou CIDR du serveur Next).
    */
    'ssr' => [
        'key' => env('SSR_SERVICE_KEY'),
        'per_minute' => 6000,
        'per_client_per_minute' => 300,
        'allowed_ips' => env('SSR_ALLOWED_IPS'),
    ],

];
