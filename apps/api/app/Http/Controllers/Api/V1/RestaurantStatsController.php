<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RestaurantStatsRequest;
use App\Models\Restaurant;
use App\Models\RestaurantDailyStat;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Statistiques privées du restaurateur (ticket #48).
 *
 * Lecture seule sur les agrégats quotidiens. L'isolation est portée par la
 * Policy `RestaurantPolicy::viewStats` : un restaurateur ne lit jamais les
 * statistiques d'un autre restaurant.
 */
class RestaurantStatsController extends Controller
{
    use AbortsWithErrorCode;

    /**
     * Plan du pilote (ticket #64) : gratuit, sans facturation et sans donnée
     * de paiement. Les offres payantes viendront avec la table `plans`
     * (suivi #70).
     *
     * @var array{code: string, is_free: bool, price: int, currency: string, billing: string}
     */
    private const PILOT_PLAN = [
        'code' => 'free',
        'is_free' => true,
        'price' => 0,
        'currency' => 'XOF',
        'billing' => 'none',
    ];

    public function __invoke(RestaurantStatsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveRestaurant($request, $user);

        if (! Gate::forUser($user)->allows('viewStats', $restaurant)) {
            $this->abortForbidden();
        }

        [$from, $to] = $request->range();

        $rows = RestaurantDailyStat::query()
            ->where('restaurant_id', $restaurant->id)
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->keyBy(static fn (RestaurantDailyStat $row): string => $row->date->toDateString());

        $daily = [];
        $totals = [
            'views' => 0,
            'clicks' => 0,
            'orders' => 0,
            'revenue' => 0,
        ];

        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $date = $day->toDateString();
            $row = $rows->get($date);

            $entry = [
                'date' => $date,
                'views' => (int) ($row->views ?? 0),
                'clicks' => (int) ($row->clicks ?? 0),
                'orders' => (int) ($row->orders ?? 0),
                'revenue' => (int) ($row->revenue ?? 0),
            ];

            $totals['views'] += $entry['views'];
            $totals['clicks'] += $entry['clicks'];
            $totals['orders'] += $entry['orders'];
            $totals['revenue'] += $entry['revenue'];

            $daily[] = $entry;
        }

        return response()->json([
            'restaurant' => [
                'id' => $restaurant->id,
                'name' => $restaurant->name,
                'slug' => $restaurant->slug,
                'onboarding_status' => $restaurant->onboarding_status?->value ?? 'pending',
                'is_active' => (bool) $restaurant->is_active,
                // Même règle que la fiche privée : le web n'a pas à recalculer
                // la visibilité publique (ADR-027).
                'is_public' => $restaurant->isPubliclyVisible(),
                'menu_updated_at' => $restaurant->menu_updated_at?->toISOString(),
                'freshness_days' => $restaurant->freshnessDays(),
            ],
            'period' => $request->period(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'currency' => 'XOF',
            // Plan du pilote : gratuit et sans facturation. Aucun prix, moyen
            // de paiement ou échéance n'entre dans cette réponse.
            'plan' => self::PILOT_PLAN,
            'totals' => $totals,
            'daily' => $daily,
        ]);
    }

    private function resolveRestaurant(RestaurantStatsRequest $request, User $user): Restaurant
    {
        $slug = $request->input('restaurant');

        if (is_string($slug) && $slug !== '') {
            $restaurant = Restaurant::where('slug', $slug)->first();

            // Même invariant que `ResolvesRestaurant` : une fiche désactivée
            // n'expose rien, même à son propriétaire.
            if ($restaurant === null || ! $restaurant->is_active) {
                $this->abortWithErrorCode('RESTAURANT_NOT_FOUND', 'Restaurant introuvable.', 404);
            }

            return $restaurant;
        }

        $restaurant = $user->restaurants()
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($restaurant === null) {
            $this->abortForbidden();
        }

        return $restaurant;
    }
}
