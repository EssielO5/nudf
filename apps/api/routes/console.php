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
