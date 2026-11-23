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
