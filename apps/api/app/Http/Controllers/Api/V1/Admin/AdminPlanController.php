<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AssignRestaurantPlanRequest;
use App\Http\Resources\AdminPlanResource;
use App\Http\Resources\RestaurantSubscriptionResource;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\User;
use App\Subscriptions\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Catalogue des plans et assignation admin (ticket #85, ADR-033).
 *
 * L'admin choisit un code de plan, jamais un prix : le serveur relit le plan
 * en base, refuse un plan inconnu ou inactif et journalise le changement.
 * Aucune facturation, aucun moyen de paiement et aucune donnée carte.
 */
final class AdminPlanController extends Controller
{
    use AbortsWithErrorCode;

    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly AuditRecorder $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        if (! Gate::forUser($admin)->allows('viewAny', Plan::class)) {
            $this->abortForbidden();
        }

        $plans = Plan::query()
            ->orderBy('price')
            ->orderBy('code')
            ->get();

        return response()->json([
            'data' => AdminPlanResource::collection($plans),
        ]);
    }

    public function assign(
        AssignRestaurantPlanRequest $request,
        string $restaurant,
    ): JsonResponse {
        /** @var User $admin */
        $admin = $request->user();
        $model = Restaurant::find($restaurant);

        if ($model === null) {
            $this->abortWithErrorCode('RESTAURANT_NOT_FOUND', 'Restaurant introuvable.', 404);
        }

        if (! Gate::forUser($admin)->allows('assignPlan', $model)) {
            $this->abortForbidden();
        }

        $code = (string) $request->validated('plan');
        $plan = Plan::query()->where('code', $code)->first();

        if ($plan === null) {
            $this->abortWithErrorCode(
                'PLAN_NOT_FOUND',
                'Ce plan n\'existe pas.',
                422,
            );
        }

        if (! $plan->is_active) {
            $this->abortWithErrorCode(
                'PLAN_INACTIVE',
                'Ce plan n\'est pas actif.',
                422,
            );
        }

        $before = $this->subscriptions->current($model);
        $subscription = $this->subscriptions->assign($model, $plan);
        $after = $this->subscriptions->current($model);

        if ($before->plan->code !== $after->plan->code
            || $before->status !== $after->status) {
            $this->audit->subscriptionChanged($admin, $subscription, $model, $before, $after);
        }

        return response()->json([
            'subscription' => new RestaurantSubscriptionResource($after),
        ]);
    }
}
