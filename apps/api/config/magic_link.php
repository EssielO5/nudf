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

    // Durée de validité par défaut d'un lien signé, en jours.
    // ADR-010 fixe 30 jours : tout changement de durée demande un ADR.
    'days' => 30,

];
