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

];
