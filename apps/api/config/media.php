<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Budget de lecture publique des médias
    |--------------------------------------------------------------------------
    |
    | L'optimiseur Next charge les photos côté serveur : toutes les visites
    | partagent l'IP du serveur web. Un budget séparé des lectures JSON évite
    | qu'un menu à cache froid ou une rafale de variantes d'image affame les
    | autres lectures. 900 req/min couvre environ 15 chargements à froid d'un
    | menu de 60 photos ; le cache d'un an n'étant plus utilisé, la valeur est
    | à remesurer avant la mise en service.
    |
    */

    'public_per_minute' => (int) env('MEDIA_PUBLIC_PER_MINUTE', 900),

    /*
    |--------------------------------------------------------------------------
    | Quota de stockage par restaurant
    |--------------------------------------------------------------------------
    |
    | Les limites par fichier (5 Mo par plat, 25 Mo couverture et logo) ne
    | bornent pas le total : 500 plats à 5 Mo représenteraient 2,5 Go. Le quota
    | couvre la couverture, le logo et toutes les photos de plats, et se vérifie
    | sous verrou de la fiche pour rester strict en cas d'uploads concurrents.
    |
    */

    'max_bytes_per_restaurant' => (int) env(
        'MEDIA_MAX_BYTES_PER_RESTAURANT',
        300 * 1024 * 1024,
    ),

];
