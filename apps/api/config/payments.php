<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Prestataire de paiement (ticket #82, ADR-032)
    |--------------------------------------------------------------------------
    |
    | `fedapay` est le provider de production et de sandbox. `fake` est réservé
    | aux tests et au développement local : il ne sort jamais sur le réseau.
    | `demo` valide le paiement tout de suite pour un testeur humain en local
    | (ADR-035) : aucun argent, aucun réseau. Refusé en staging et production.
    | Les secrets ne vivent que dans l'environnement, jamais en base.
    |
    */

    'provider' => env('PAYMENT_PROVIDER', 'fedapay'),

    /*
    |--------------------------------------------------------------------------
    | Échéance d'une intention de paiement
    |--------------------------------------------------------------------------
    |
    | Une tentative non payée au-delà de ce délai est expirée par
    | `orders:expire`, puis la commande encore en attente est annulée.
    |
    */

    'checkout_ttl_minutes' => (int) env('PAYMENTS_CHECKOUT_TTL_MINUTES', 30),

    /*
    |--------------------------------------------------------------------------
    | Tolérance des webhooks
    |--------------------------------------------------------------------------
    |
    | Le timestamp signé doit rester dans cette fenêtre. Valeur par défaut
    | alignée sur la librairie FedaPay (300 secondes).
    |
    */

    'webhook_tolerance_seconds' => (int) env('PAYMENTS_WEBHOOK_TOLERANCE_SECONDS', 300),

    /*
    |--------------------------------------------------------------------------
    | Retour navigateur
    |--------------------------------------------------------------------------
    |
    | URL fixe configurée côté serveur, jamais fournie par le client. La page
    | web relit ensuite le statut par une URL signée : les paramètres de
    | retour du prestataire ne font jamais autorité.
    |
    */

    'return_url' => env(
        'PAYMENTS_RETURN_URL',
        rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/')
            .'/'.env('FRONTEND_LOCALE', 'fr').'/paiement/retour',
    ),

    /*
    |--------------------------------------------------------------------------
    | Sandbox en production
    |--------------------------------------------------------------------------
    |
    | La production refuse FEDAPAY_ENV=sandbox par défaut. Une démonstration
    | explicitement assumée doit poser PAYMENTS_ALLOW_SANDBOX=true, et le boot
    | journalise un avertissement. Ne jamais activer pour encaisser de vrais
    | fonds.
    |
    */

    'allow_sandbox' => (bool) env('PAYMENTS_ALLOW_SANDBOX', false),

    'fedapay' => [
        'secret_key' => env('FEDAPAY_SECRET_KEY'),
        'public_key' => env('FEDAPAY_PUBLIC_KEY'),
        'environment' => env('FEDAPAY_ENV', 'sandbox'),
        'webhook_secret' => env('FEDAPAY_WEBHOOK_SECRET'),
        'country' => env('FEDAPAY_COUNTRY', 'bj'),
    ],

    'fake' => [
        // Secret local uniquement : les tests le remplacent explicitement.
        // Une valeur vide retombe sur le secret de développement, pour que le
        // parcours e2e local fonctionne sans configuration supplémentaire.
        'webhook_secret' => env('PAYMENTS_FAKE_WEBHOOK_SECRET')
            ?: 'fake-payment-webhook-secret',
    ],

    /*
    |--------------------------------------------------------------------------
    | Frais du prestataire (ticket #84, ADR-019)
    |--------------------------------------------------------------------------
    |
    | Taux en pourcentage, supportés par le restaurant et déduits du
    | reversement. Valeurs de départ confirmées dans ADR-019 ; elles doivent
    | être reconfirmées par écrit avant le live. Aucune valeur en dur dans le
    | calcul.
    |
    */

    'fees' => [
        'mtn_mobile_money' => (float) env('PAYMENTS_FEE_MTN_PERCENT', 1.8),
        'moov_money' => (float) env('PAYMENTS_FEE_MOOV_PERCENT', 1.8),
        'celtiis_cash' => (float) env('PAYMENTS_FEE_CELTIIS_PERCENT', 1.8),
        'card' => (float) env('PAYMENTS_FEE_CARD_PERCENT', 3.6),
        'other' => (float) env('PAYMENTS_FEE_OTHER_PERCENT', 1.8),
        // Paiement simulé (mode démo) : aucun frais, aucun argent réel.
        'demo' => 0.0,
    ],

    /*
    |--------------------------------------------------------------------------
    | Remboursement MTN automatique (ticket #84)
    |--------------------------------------------------------------------------
    |
    | FedaPay n'expose pas d'API de remboursement de transaction : le parcours
    | automatique MTN passe par un payout Mobile Money vers le client. Ce mode
    | est explicitement configurable, jamais choisi par le client.
    |
    */

    'fedapay_refund_payout_mode' => env('PAYMENTS_FEDAPAY_REFUND_MODE', 'mtn_open'),

];
