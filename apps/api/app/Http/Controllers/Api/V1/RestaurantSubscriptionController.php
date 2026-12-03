<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesOwnedRestaurant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SubscriptionCheckoutRequest;
use App\Http\Resources\PlanSummaryResource;
use App\Http\Resources\RestaurantSubscriptionResource;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\User;
use App\Payments\PaymentMode;
use App\Subscriptions\DemoSubscriptionCheckout;
use App\Subscriptions\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Plan et statut d'abonnement du restaurateur connecté (ticket #85, ADR-033).
 *
 * Aucun identifiant de restaurant dans l'URL : la cible est toujours la fiche
 * du compte. Le plan gratuit est renvoyé par défaut même sans ligne
 * d'abonnement. La souscription payée n'existe qu'en mode démo (ADR-035).
 */
final class RestaurantSubscriptionController extends Controller
{
    use ResolvesOwnedRestaurant;

    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly DemoSubscriptionCheckout $checkout,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor(
            $user,
            'viewSubscription',
            Restaurant::class,
        );

        return response()->json([
            'subscription' => new RestaurantSubscriptionResource(
                $this->subscriptions->current($restaurant),
            ),
        ]);
    }

    /**
     * Offres actives, avec prix lus en base (jamais de limites internes).
     */
    public function plans(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->resolveOwnedRestaurantFor($user, 'viewSubscription', Restaurant::class);

        $plans = Plan::query()
            ->where('is_active', true)
            ->orderBy('price')
            ->orderBy('code')
            ->get();

        return response()->json([
            'plans' => PlanSummaryResource::collection($plans),
            'demo_mode' => PaymentMode::isDemo(),
        ]);
    }

    public function checkout(SubscriptionCheckoutRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor(
            $user,
            'purchaseSubscription',
            Restaurant::class,
        );

        // Aucune souscription en libre-service sans paiement réel branché :
        // hors démo, l'activation reste une action admin (ADR-033).
        if (! PaymentMode::isDemo()) {
            $this->abortWithErrorCode(
                'SUBSCRIPTION_PAYMENT_UNAVAILABLE',
                'La souscription en ligne n\'est pas disponible.',
                409,
            );
        }

        $plan = Plan::query()->where('code', (string) $request->validated('plan_code'))->first();

        if ($plan === null) {
            $this->abortWithErrorCode('PLAN_NOT_FOUND', 'Ce plan n\'existe pas.', 422);
        }

        if (! $plan->is_active) {
            $this->abortWithErrorCode('PLAN_INACTIVE', 'Ce plan n\'est pas actif.', 422);
        }

        if ($plan->isFree()) {
            $this->abortWithErrorCode('PLAN_NOT_PAYABLE', 'Ce plan est gratuit.', 422);
        }

        $purchase = $this->checkout->purchase($user, $restaurant, $plan);
        $payment = $purchase->payment;

        return response()->json([
            'subscription' => new RestaurantSubscriptionResource($purchase->subscription),
            'payment' => [
                'reference' => (string) $payment->merchant_reference,
                'status' => (string) $payment->status,
                'method' => $payment->method,
                'amount' => (int) $payment->amount,
                'currency' => (string) $payment->currency,
                'paid_at' => $payment->paid_at?->toISOString(),
            ],
        ], $purchase->created ? 201 : 200);
    }
}
