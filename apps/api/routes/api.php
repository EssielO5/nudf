<?php

use App\Http\Controllers\Api\V1\RestaurantController;
use Illuminate\Support\Facades\Route;

// API publique v1 — découverte (contrat : docs/annexes/endpoints-v1.md).
Route::prefix('v1')->group(function (): void {
    Route::get('restaurants', [RestaurantController::class, 'index'])->name('api.v1.restaurants.index');
    Route::get('restaurants/{slug}', [RestaurantController::class, 'show'])
        ->where('slug', '[A-Za-z0-9\-]+')
        ->name('api.v1.restaurants.show');
    Route::get('restaurants/{slug}/menu', [RestaurantController::class, 'menu'])
        ->where('slug', '[A-Za-z0-9\-]+')
        ->name('api.v1.restaurants.menu');
});
