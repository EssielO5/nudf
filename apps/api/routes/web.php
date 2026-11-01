<?php

use Illuminate\Support\Facades\Route;

// API pure JSON (ADR-003) : aucune vue Blade - les vues du squelette Laravel
// ont été supprimées (lot 0-B). `/` = sonde d'info, pas une page.
Route::get('/', function () {
    return response()->json([
        'app' => config('app.name'),
        'api' => '/api/v1',
    ]);
});
