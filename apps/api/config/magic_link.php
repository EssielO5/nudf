<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Base web de l'écran restaurateur
    |--------------------------------------------------------------------------
    |
    | Le lien livré au Restaurateur est une URL web ouvrant /fr/r/{slug}.
    | Il reprend la signature et l'expiration de la route de lecture API :
    | la page les transmet telle quelle (cf. ADR-010, ticket #33).
    |
    */

    'web_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    // Préfixe de langue de l'écran restaurateur (/fr/r/{slug}).
    // L'écran n'existe qu'en français aujourd'hui : les traductions
    // anglaises (ticket #32) choisiront cette valeur par langue d'email.
    'web_locale' => env('MAGIC_LINK_LOCALE', 'fr'),

    // Durée de validité d'un lien signé, en jours.
    // ADR-010 fixe 30 jours : tout changement de durée demande un ADR.
    // En production la valeur est verrouillée à 30 : la variable d'environnement
    // ne sert qu'en local et en test (surcharge de config dans les tests,
    // MAGIC_LINK_DAYS dans l'e2e pour simuler un lien expiré).
    // En production, toute modification durable de cette valeur reste un
    // changement de durée au sens d'ADR-010 et demande un ADR.
    'days' => env('APP_ENV', 'production') === 'production' ? 30 : (int) env('MAGIC_LINK_DAYS', 30),

];
