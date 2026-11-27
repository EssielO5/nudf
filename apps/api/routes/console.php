<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Relances fraîcheur des menus (ADR-010) : quotidien 08h, fenêtres J+7/J+14
// calculées dans la commande.
Schedule::command('restaurants:remind-stale')->dailyAt('08:00');

// Agrégats d'analyse (ticket #48) : granularité quotidienne, recalcul horaire
// pour garder la journée en cours juste. Idempotent et sans chevauchement.
Schedule::command('analytics:aggregate')->hourlyAt(5)->withoutOverlapping();

// Purge des événements bruts au-delà de la rétention (90 jours par défaut).
// Les agrégats quotidiens restent la source historique.
Schedule::command('analytics:prune')->dailyAt('03:15')->withoutOverlapping();

// Purge du journal d'audit au-delà de 12 mois (ADR-021, ticket #55).
// Idempotente et sans chevauchement : une seconde exécution ne supprime rien.
Schedule::command('audit:prune')->dailyAt('03:30')->withoutOverlapping();

// Les jobs d'audit en échec recopient le payload dans `failed_jobs` : on ne
// garde pas ces données personnelles indéfiniment. 48 h suffisent au support.
// La purge est limitée à WriteAuditEvent : les échecs de paiement ou de
// remboursement ne doivent pas disparaître avec elle.
Schedule::command('audit:prune-failed')->dailyAt('03:45')->withoutOverlapping();

// Les emails en file en échec contiennent l'adresse du destinataire (PII) :
// même rétention courte que les jobs d'audit, sans toucher aux paiements.
Schedule::command('mail:prune-failed')->dailyAt('03:50')->withoutOverlapping();

// Purge du journal d'erreurs au-delà de 90 jours (ADR-021, ticket #56).
// Idempotente et sans chevauchement : une seconde exécution ne supprime rien.
Schedule::command('errors:prune')->dailyAt('04:00')->withoutOverlapping();

// Purge des brouillons de photos laissés par un crash (ticket #63).
// Un staging n'est jamais public ; le supprimer ne casse aucune fiche.
Schedule::command('media:prune')->dailyAt('04:15')->withoutOverlapping();

// Anonymisation des PII des commandes invitées anciennes (ADR-028, #72).
// La commande et ses montants restent la pièce comptable ; seuls nom,
// téléphone, adresse et note sont effacés après la rétention.
Schedule::command('orders:anonymize')->dailyAt('04:30')->withoutOverlapping();

// Annulation des commandes sans réponse restaurant (ticket #73, ADR-028).
// Le délai de 10 minutes est lu dans `orders.acceptance_timeout_minutes` ;
// chaque ligne est verrouillée pour ne pas courir avec une acceptation.
Schedule::command('orders:expire')->everyMinute()->withoutOverlapping();
