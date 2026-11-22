<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Fuseau des agrégats quotidiens
    |--------------------------------------------------------------------------
    |
    | Les horodatages sont stockés en UTC. Les journées des statistiques
    | restaurateur sont découpées dans le fuseau local du marché (Cotonou,
    | UTC+1), pour qu'une commande de 23 h 30 compte le bon jour. Surchargeable
    | par ANALYTICS_TIMEZONE sans changer le reste de l'application.
    |
    */

    'timezone' => env('ANALYTICS_TIMEZONE', 'Africa/Porto-Novo'),

];
