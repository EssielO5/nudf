<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Audit\AuditRecorder;
use App\Enums\RestaurantOnboardingStatus;
use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAdminRestaurantsRequest;
use App\Http\Requests\Api\V1\RestaurantOnboardingReasonRequest;
use App\Http\Resources\AdminRestaurantResource;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Validation admin des restaurants (ticket #60, ADR-027).
 *
 * L'admin liste les demandes, approuve, refuse avec un motif ou suspend.
 * Chaque décision est verrouillée en base et auditée. Un restaurant refusé ou
 * suspendu disparaît des routes publiques : la visibilité exige `approved`.
 */
final class AdminRestaurantController extends Controller
{
    use AbortsWithErrorCode;

    public function __construct(private readonly AuditRecorder $audit) {}

    public function index(ListAdminRestaurantsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('viewAnyOnboarding', Restaurant::class)) {
            $this->abortForbidden();
        }

        $query = Restaurant::query()->with(['owner', 'activeSubscription.planRecord']);

        $status = $request->status();

        if ($status !== null) {
            $query->where('onboarding_status', $status);
        }

        $city = $request->input('city');

        if (is_string($city) && $city !== '') {
            $query->where('city', $city);
        }

        $search = $request->search();

        if ($search !== null) {
            // Échappement des jokers SQL : la recherche reste une recherche,
            // pas un moyen d'élargir la requête.
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->whereRaw("name ILIKE ? ESCAPE '\\'", ['%'.$escaped.'%']);
        }

        // Les demandes en attente d'abord, puis les refus et suspensions à
        // traiter ; les fiches publiées ferment la marche.
        $query->orderByRaw("CASE onboarding_status
            WHEN 'pending' THEN 0
            WHEN 'rejected' THEN 1
            WHEN 'suspended' THEN 2
            ELSE 3
        END")->orderByDesc('created_at')->orderBy('id');

        $restaurants = $query
            ->paginate($request->perPage())
            ->appends($request->query());

        // Trace écrite avant la réponse : la liste expose le contact du
        // responsable des fiches non publiées (#66).
        $this->audit->adminRestaurantsListed($user, $request->appliedFilterNames());

        return response()->json([
            'data' => AdminRestaurantResource::collection($restaurants),
            'meta' => [
                'current_page' => $restaurants->currentPage(),
                'total' => $restaurants->total(),
                'per_page' => $restaurants->perPage(),
                'last_page' => $restaurants->lastPage(),
                'prev' => $restaurants->previousPageUrl(),
                'next' => $restaurants->nextPageUrl(),
            ],
        ]);
    }

    public function approve(Request $request, string $restaurant): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $model = $this->findRestaurant($restaurant);
        $this->authorizeReview($admin, $model);

        $from = $this->decide(
            $model,
            $admin,
            static function (Restaurant $locked): ?string {
                if ($locked->onboarding_status === RestaurantOnboardingStatus::Approved) {
                    return 'ONBOARDING_ALREADY_APPROVED';
                }

                return null;
            },
            static function (Restaurant $locked, User $admin): void {
                $locked->applyOnboardingDecision(
                    RestaurantOnboardingStatus::Approved,
                    null,
                    $admin,
                );
            },
        );

        $this->audit->restaurantOnboardingApproved($admin, $model, $from);

        return $this->decisionResponse($model);
    }

    public function reject(
        RestaurantOnboardingReasonRequest $request,
        string $restaurant,
    ): JsonResponse {
        /** @var User $admin */
        $admin = $request->user();
        $model = $this->findRestaurant($restaurant);
        $this->authorizeReview($admin, $model);
        $reason = (string) $request->validated('reason');

        $from = $this->decide(
            $model,
            $admin,
            static function (Restaurant $locked): ?string {
                return $locked->onboarding_status === RestaurantOnboardingStatus::Pending
                    ? null
                    : 'ONBOARDING_INVALID_TRANSITION';
            },
            static function (Restaurant $locked, User $admin) use ($reason): void {
                $locked->applyOnboardingDecision(
                    RestaurantOnboardingStatus::Rejected,
                    $reason,
                    $admin,
                );
            },
        );

        $this->audit->restaurantOnboardingRejected($admin, $model, $from, $reason);

        return $this->decisionResponse($model);
    }

    public function suspend(
        RestaurantOnboardingReasonRequest $request,
        string $restaurant,
    ): JsonResponse {
        /** @var User $admin */
        $admin = $request->user();
        $model = $this->findRestaurant($restaurant);
        $this->authorizeReview($admin, $model);
        $reason = (string) $request->validated('reason');

        $from = $this->decide(
            $model,
            $admin,
            static function (Restaurant $locked): ?string {
                return $locked->onboarding_status === RestaurantOnboardingStatus::Approved
                    ? null
                    : 'ONBOARDING_INVALID_TRANSITION';
            },
            static function (Restaurant $locked, User $admin) use ($reason): void {
                $locked->applyOnboardingDecision(
                    RestaurantOnboardingStatus::Suspended,
                    $reason,
                    $admin,
                );
            },
        );

        $this->audit->restaurantOnboardingSuspended($admin, $model, $from, $reason);

        return $this->decisionResponse($model);
    }

    private function findRestaurant(string $id): Restaurant
    {
        $restaurant = Restaurant::with('owner')->find($id);

        if ($restaurant === null) {
            $this->abortWithErrorCode('RESTAURANT_NOT_FOUND', 'Restaurant introuvable.', 404);
        }

        return $restaurant;
    }

    /**
     * Applique une décision sous verrou et renvoie le statut précédent, ou
     * refuse la transition (409) avant toute écriture.
     *
     * @param  \Closure(Restaurant): ?string  $refusal  code d'erreur ou null
     * @param  \Closure(Restaurant, User): void  $apply
     */
    private function decide(
        Restaurant $restaurant,
        User $admin,
        \Closure $refusal,
        \Closure $apply,
    ): string {
        return DB::transaction(function () use ($restaurant, $admin, $refusal, $apply): string {
            $locked = Restaurant::whereKey($restaurant->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                $this->abortWithErrorCode('RESTAURANT_NOT_FOUND', 'Restaurant introuvable.', 404);
            }

            $code = $refusal($locked);

            if ($code !== null) {
                $this->abortWithErrorCode(
                    $code,
                    $code === 'ONBOARDING_ALREADY_APPROVED'
                        ? 'Ce restaurant est déjà approuvé.'
                        : 'Cette transition d\'onboarding n\'est pas autorisée.',
                    409,
                );
            }

            $from = $locked->onboarding_status->value;

            $apply($locked, $admin);
            $locked->save();

            return $from;
        });
    }

    private function authorizeReview(User $admin, Restaurant $restaurant): void
    {
        if (! Gate::forUser($admin)->allows('reviewOnboarding', $restaurant)) {
            $this->abortForbidden();
        }
    }

    private function decisionResponse(Restaurant $restaurant): JsonResponse
    {
        return response()->json([
            'restaurant' => new AdminRestaurantResource($restaurant->fresh('owner')),
        ]);
    }
}
