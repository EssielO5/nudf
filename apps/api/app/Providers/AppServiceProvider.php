<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Order;
use App\Models\Restaurant;
use App\Observers\OrderAuditObserver;
use App\Observers\OrderObserver;
use App\Observers\RestaurantAuditObserver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Service Provider racine.
 * Source : ADR-007a §Rate limiting (10 req/min sur /api/v1/auth/*).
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
     * Définit les limiteurs de débit utilisés dans routes/api.php.
     * - `auth` : 10 req/min/IP (cf. ADR-007a - protection brute-force).
     * - `api`  : 60 req/min/IP (défaut raisonnable pour MVP).
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by(optional($request->user())->id ?: $request->ip());
        });
    }
}
