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

    // Durée de validité d'un lien signé, en jours.
    // ADR-010 fixe 30 jours : tout changement de durée demande un ADR.
    // Surchargée en test via MAGIC_LINK_DAYS (l'option --days de
    // `restaurant:link` a été retirée : la durée ne se pilote plus à la main).
    // En production, toute modification durable de cette valeur reste un
    // changement de durée au sens d'ADR-010 et demande un ADR.
    'days' => (int) env('MAGIC_LINK_DAYS', 30),

];
