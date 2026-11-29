<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Commandes invitées
    |--------------------------------------------------------------------------
    |
    | Rétention des données personnelles portées par une commande invitée
    | (nom, téléphone, adresse, note). Au-delà de ce délai, la commande reste
    | une pièce comptable (référence, montants, statut) mais les champs
    | personnels sont effacés par `orders:anonymize` (ADR-028). Un compte client
    | n'est pas concerné : ses données suivent la politique du compte.
    |
    */

    'guest_pii_retention_days' => (int) env('ORDERS_GUEST_PII_RETENTION_DAYS', 365),

    /*
    |--------------------------------------------------------------------------
    | Délai d'acceptation restaurant
    |--------------------------------------------------------------------------
    |
    | Une commande cash reste en attente d'acceptation pendant ce délai
    | (10 minutes par défaut, ticket #73). Passé ce délai, `orders:expire`
    | l'annule et le client est informé. Une commande en ligne ne commence à
    | vieillir qu'après `paid_at` (ADR-032) ; une commande payée puis annulée
    | est marquée pour remboursement.
    |
    */

    'acceptance_timeout_minutes' => (int) env('ORDERS_ACCEPTANCE_TIMEOUT_MINUTES', 10),

];
