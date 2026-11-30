<?php

declare(strict_types=1);

namespace App\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Source unique du plan courant et de l'abonnement gratuit (ADR-033).
 *
 * Le plan `free` vient de la base, créé par la migration depuis
 * `config/plans.php`. Une fiche sans abonnement actif reçoit ce plan à la
 * lecture ; l'onboarding matérialise la ligne gratuite dans sa transaction.
 * Aucune limite de plan n'est évaluée pendant le pilote.
 */
final class SubscriptionService
{
    public function current(Restaurant $restaurant): CurrentSubscription
    {
        $subscription = $this->activeQuery($restaurant->id)->with('planRecord')->first();

        if ($subscription === null || $subscription->planRecord === null) {
            return $this->freeDefault();
        }

        $status = $subscription->status;
        $isActive = $subscription->isCurrent();

        if ($isActive === false && $subscription->ends_at !== null && $subscription->ends_at->isPast()) {
            $status = SubscriptionStatus::Expired;
        }

        return new CurrentSubscription(
            $subscription->planRecord,
            $status,
            $isActive,
            $subscription->starts_at,
            $subscription->ends_at,
        );
    }

    /**
     * Crée ou réactive l'abonnement gratuit d'une fiche, de façon idempotente.
     *
     * Un abonnement actif existant n'est jamais remplacé : seule une ligne
     * historique sans plan (ancien ENUM) est rattachée au plan gratuit. Une
     * fiche sans abonnement actif reçoit une nouvelle ligne gratuite, sans
     * écraser un ancien abonnement payant conservé comme historique.
     */
    public function ensureFree(Restaurant $restaurant): Subscription
    {
        return DB::transaction(function () use ($restaurant): Subscription {
            Restaurant::whereKey($restaurant->getKey())->lockForUpdate()->first();

            $plan = $this->freePlan();
            $now = now();

            $active = $this->activeQuery((int) $restaurant->getKey())
                ->lockForUpdate()
                ->first();

            if ($active !== null) {
                if ($active->plan_id !== null) {
                    return $active->fresh('planRecord');
                }

                $this->applyFree($active, $plan, $now);

                return $active->fresh('planRecord');
            }

            $latest = Subscription::query()
                ->where('restaurant_id', $restaurant->getKey())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($latest !== null && $latest->plan_id === null) {
                $this->applyFree($latest, $plan, $now);

                return $latest->fresh('planRecord');
            }

            $subscription = new Subscription;
            $subscription->restaurant_id = $restaurant->getKey();
            $this->applyFree($subscription, $plan, $now);

            return $subscription->fresh('planRecord');
        });
    }

    /**
     * Active un plan pour une fiche, sous verrou (assignation admin).
     *
     * Seul le plan choisi est écrit : les dates de facturation, le prix et le
     * moyen de paiement restent hors de cette action. Une ancienne ligne
     * inactive est conservée comme historique.
     *
     * L'état avant et après est capturé dans la même transaction, après le
     * verrou de la fiche : l'audit et la réponse décrivent exactement cette
     * assignation, même si un autre admin agit aussitôt après.
     */
    public function assign(Restaurant $restaurant, Plan $plan): SubscriptionAssignment
    {
        return DB::transaction(function () use ($restaurant, $plan): SubscriptionAssignment {
            Restaurant::whereKey($restaurant->getKey())->lockForUpdate()->first();

            $before = $this->current($restaurant);

            $subscription = $this->activeQuery((int) $restaurant->getKey())
                ->lockForUpdate()
                ->first();

            if ($subscription === null) {
                $subscription = new Subscription;
                $subscription->restaurant_id = $restaurant->getKey();
                $subscription->starts_at = now();
            }

            $subscription->plan_id = $plan->getKey();
            $subscription->status = SubscriptionStatus::Active;
            $subscription->is_active = true;
            $subscription->ends_at = null;
            $subscription->save();

            $after = $this->current($restaurant);

            return new SubscriptionAssignment(
                $subscription->fresh('planRecord'),
                $before,
                $after,
            );
        });
    }

    public function freePlan(): Plan
    {
        $code = (string) config('plans.free.code', 'free');
        $plan = Plan::query()->where('code', $code)->first();

        if ($plan === null) {
            throw new RuntimeException(
                'Plan gratuit introuvable : exécutez les migrations avant toute lecture d’abonnement.',
            );
        }

        return $plan;
    }

    private function applyFree(Subscription $subscription, Plan $plan, CarbonInterface $now): void
    {
        $subscription->plan_id = $plan->getKey();
        $subscription->status = SubscriptionStatus::Active;
        $subscription->is_active = true;
        $subscription->ends_at = null;

        if ($subscription->starts_at === null) {
            $subscription->starts_at = $now;
        }

        $subscription->save();
    }

    private function freeDefault(): CurrentSubscription
    {
        return new CurrentSubscription(
            $this->freePlan(),
            SubscriptionStatus::Active,
            true,
            null,
            null,
        );
    }

    private function activeQuery(int $restaurantId): Builder
    {
        return Subscription::query()
            ->where('restaurant_id', $restaurantId)
            ->where('is_active', true)
            ->whereNull('deleted_at');
    }
}
