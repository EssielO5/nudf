<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Order;
use App\Models\Restaurant;
use App\Observers\OrderAuditObserver;
use App\Observers\OrderObserver;
use App\Observers\RestaurantAuditObserver;
use App\RateLimiting\SsrServiceKey;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Service Provider racine.
 * Source : ADR-007a §Rate limiting, ticket #54 pour les budgets publics.
 */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureRateLimiting();

        // Journal d'audit métier (ticket #55) : commandes, paiements,
        // remboursements et changements de fiche sont tracés au niveau modèle,
        // pour que les endpoints des lots suivants n'aient rien à dupliquer.
        // L'audit est enregistré avant l'analytics : une erreur du journal
        // d'analyse ne doit jamais empêcher la preuve d'audit.
        Order::observe(OrderAuditObserver::class);
        Restaurant::observe(RestaurantAuditObserver::class);

        // Journal d'analyse (ticket #48) : le cycle de vie de la commande est
        // observé au niveau modèle, sans dépendre d'un endpoint particulier.
        Order::observe(OrderObserver::class);
    }

    /**
     * Définit les limiteurs de débit utilisés dans routes/api.php (#54).
     *
     * - `public-reads`  : 300 req/min/IP, liste, fiche, menu et lien magique.
     *   Une clé de service valide (SSR Next) ne consomme pas ce budget et
     *   dispose d'un plafond séparé de 6000 req/min (anti-abus).
     * - `public-writes` : 60 req/min/IP, clic public et actions du lien magique.
     *   La clé de service n'y donne aucun droit.
     * - `auth`          : 10 req/min/IP (ADR-007a, protection brute-force).
     * - `api`           : 60 req/min par utilisateur authentifié (ou IP).
     *
     * Chaque route porte explicitement son limiteur : `throttleApi()` n'est
     * plus appelé, car il plafonnait toutes les lectures à 60. Le test
     * `ApiRoutesThrottleTest` refuse une route API sans throttle.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('public-reads', function (Request $request) {
            if (SsrServiceKey::matches($request)) {
                // Plafond anti-abus, pas un budget produit : une clé fuie ne
                // doit pas ouvrir un débit illimité sur les lectures.
                return Limit::perMinute(
                    max(1, (int) config('services.ssr.per_minute', 6000)),
                )->by('ssr');
            }

            return Limit::perMinute(300)->by($request->ip());
        });

        RateLimiter::for('public-writes', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by(optional($request->user())->id ?: $request->ip());
        });
    }
}
