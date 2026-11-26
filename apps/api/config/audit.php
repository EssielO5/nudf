<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Rétention du journal d'audit métier
    |--------------------------------------------------------------------------
    |
    | ADR-021 fixe la rétention à 12 mois : `audit:prune` supprime uniquement
    | les événements strictement antérieurs à cette fenêtre. Toute évolution
    | de cette durée passe par un nouvel ADR, pas par une variable
    | d'environnement.
    |
    */

    'retention_months' => 12,

    /*
    |--------------------------------------------------------------------------
    | Taille maximale d'un payload avant / après
    |--------------------------------------------------------------------------
    |
    | Les payloads sont expurgés puis encodés en JSON. Au-delà de cette
    | limite, le service remplace le contenu par un marqueur de troncature
    | plutôt que de stocker un payload non borné (ADR-021 §9). La valeur par
    | défaut couvre une description de fiche de 2000 caractères non ASCII.
    |
    */

    'max_payload_bytes' => (int) env('AUDIT_MAX_PAYLOAD_BYTES', 32768),

];
