<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\RestaurantController;
use App\Http\Controllers\Api\V1\RestaurantStatsController;
use App\Http\Controllers\Api\V1\RestaurateurController;
use App\Http\Middleware\RequireJson;
use App\Http\Middleware\RequireMagicLinkExpiration;
use App\Http\Middleware\ThrottleMagicLinkWrites;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// API publique v1 - découverte (contrat : docs/annexes/endpoints-v1.md).
// Routes stateless (#52) : aucune session ni cookie de session, même quand le
// navigateur envoie l'en-tête `Origin` du site.
//
// Quotas (#54, docs/annexes/rate-limits-v1.md) : lectures 300 req/min par IP,
// clics publics 60 req/min par IP, écritures du lien magique 60 req/min par
// restaurant signé. Un appel SSR portant la clé de service ne consomme pas le
// quota de lecture ; les écritures ne l'acceptent jamais.
Route::prefix('v1')->group(function (): void {
    Route::get('restaurants', [RestaurantController::class, 'index'])
        ->middleware('throttle:public-reads')
        ->name('api.v1.restaurants.index');
    Route::get('restaurants/{slug}', [RestaurantController::class, 'show'])
        ->where('slug', '[A-Za-z0-9\-]+')
        ->middleware('throttle:public-reads')
        ->name('api.v1.restaurants.show');
    Route::get('restaurants/{slug}/menu', [RestaurantController::class, 'menu'])
        ->where('slug', '[A-Za-z0-9\-]+')
        ->middleware('throttle:public-reads')
        ->name('api.v1.restaurants.menu');
    Route::post('restaurants/{slug}/click', [RestaurantController::class, 'click'])
        ->where('slug', '[A-Za-z0-9\-]+')
        ->middleware([RequireJson::class, 'throttle:public-clicks'])
        ->name('api.v1.restaurants.click');
});

// Statistiques privées du restaurateur (ticket #48, contrat ADR-005 §4).
// Lecture seule ; l'isolation entre restaurants est vérifiée par Policy.
// Stateful explicite : seules les routes authentifiées créent une session.
// Quota #54 : 60 req/min par utilisateur (le rate limit par compte viendra
// avec les comptes du lot 3).
Route::prefix('v1/restaurant')
    ->middleware([
        EnsureFrontendRequestsAreStateful::class,
        'auth:sanctum',
        'throttle:api',
    ])
    ->group(function (): void {
        Route::get('dashboard/stats', RestaurantStatsController::class)
            ->name('api.v1.restaurant.stats');
    });

// Lien magique restaurateur (ADR-010) : routes signées à expiration,
// sans compte ni session. Liens générés via `php artisan restaurant:link {slug}`.
// Quotas #54 : lecture 300 req/min (partagée avec les autres lectures
// publiques), écritures 60 req/min par restaurant, après validation de la
// signature pour qu'une rafale invalide ne consomme pas le quota.
Route::prefix('v1/r')->middleware([
    'signed',
    RequireMagicLinkExpiration::class,
])->group(function (): void {
    // Lecture de l'écran : renvoie le restaurant, le menu et les URLs
    // d'action signées. Ne touche jamais `views_count` (cf. #33).
    Route::get('{restaurant}', [RestaurateurController::class, 'show'])
        ->where('restaurant', '[A-Za-z0-9\-]+')
        ->middleware('throttle:public-reads')
        ->name('api.v1.r.show');

    Route::post('verify/{restaurant}', [RestaurateurController::class, 'verifyToday'])
        ->where('restaurant', '[A-Za-z0-9\-]+')
        ->middleware(ThrottleMagicLinkWrites::class)
        ->name('api.v1.r.verify');
    Route::patch('verify/{restaurant}/dishes/{dish}', [RestaurateurController::class, 'toggleDish'])
        ->where(['restaurant' => '[A-Za-z0-9\-]+', 'dish' => '[0-9]+'])
        ->middleware(ThrottleMagicLinkWrites::class)
        ->name('api.v1.r.toggle-dish');
});
