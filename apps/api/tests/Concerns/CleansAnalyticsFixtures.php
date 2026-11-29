<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Nettoie les fixtures créées par les tests d'analyse.
 *
 * La suite partage une base migrée et seedée une seule fois : sans ce
 * nettoyage, les restaurants de test fausseraient les comptes attendus des
 * autres tests (12 restaurants de démonstration).
 */
trait CleansAnalyticsFixtures
{
    /** @var list<int> */
    private array $analyticsRestaurantIds = [];

    /** @var list<int> */
    private array $analyticsUserIds = [];

    protected function trackAnalyticsRestaurant(Restaurant $restaurant): Restaurant
    {
        $this->analyticsRestaurantIds[] = $restaurant->id;

        return $restaurant;
    }

    protected function trackAnalyticsUser(User $user): User
    {
        $this->analyticsUserIds[] = $user->id;

        return $user;
    }

    protected function cleanUpAnalyticsFixtures(): void
    {
        if ($this->analyticsRestaurantIds !== []) {
            // Les commandes restreignent la suppression du restaurant. La
            // purge des commandes cascade vers les paiements et le journal
            // append-only des webhooks : le drapeau dédié autorise ce nettoyage
            // de fixtures, sans ouvrir la suppression en production.
            DB::statement("SELECT set_config('nudutin.payment_event_prune', 'on', false)");

            try {
                Order::withTrashed()
                    ->whereIn('restaurant_id', $this->analyticsRestaurantIds)
                    ->forceDelete();
            } finally {
                DB::statement("SELECT set_config('nudutin.payment_event_prune', 'off', false)");
            }

            DB::table('analytics_events')
                ->whereIn('restaurant_id', $this->analyticsRestaurantIds)
                ->delete();

            DB::table('restaurant_daily_stats')
                ->whereIn('restaurant_id', $this->analyticsRestaurantIds)
                ->delete();

            Restaurant::withTrashed()
                ->whereIn('id', $this->analyticsRestaurantIds)
                ->forceDelete();
        }

        if ($this->analyticsUserIds !== []) {
            User::whereIn('id', $this->analyticsUserIds)->delete();
        }
    }
}
