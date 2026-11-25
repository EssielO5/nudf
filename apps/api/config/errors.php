<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Rétention du journal d'erreurs
    |--------------------------------------------------------------------------
    |
    | ADR-021 fixe la rétention à 90 jours : `errors:prune` supprime uniquement
    | les erreurs strictement antérieures à cette fenêtre. Toute évolution de
    | cette durée passe par un nouvel ADR, pas par une variable
    | d'environnement.
    |
    */

    'retention_days' => 90,

    /*
    |--------------------------------------------------------------------------
    | Échantillonnage des erreurs répétées
    |--------------------------------------------------------------------------
    |
    | Une même erreur (même classe, même fichier, même ligne) n'est écrite
    | qu'une fois par fenêtre. Les occurrences suivantes sont ignorées ; le
    | worker ne paie donc pas une insertion par répétition. Zéro désactive
    | l'échantillonnage.
    |
    */

    'sample_seconds' => 60,

    /*
    |--------------------------------------------------------------------------
    | Bornes de stockage
    |--------------------------------------------------------------------------
    |
    | Le message, la trace et le contexte de requête sont expurgés puis
    | tronqués. Un payload trop long devient un marqueur de troncature plutôt
    | qu'une ligne non bornée (ADR-021 §9).
    |
    */

    'max_message_chars' => 2000,

    'max_trace_bytes' => 8192,

    'max_payload_bytes' => 8192,

    /*
    |--------------------------------------------------------------------------
    | Plafond du corps de requête lu pour le contexte
    |--------------------------------------------------------------------------
    |
    | Au-delà de cette taille, seul un marqueur de troncature est conservé
    | pour le corps ; le chemin, la route et la query restent disponibles.
    | Le but est de ne pas parcourir un corps géant sur le chemin d'erreur.
    |
    */

    'max_context_bytes' => 65536,

];
