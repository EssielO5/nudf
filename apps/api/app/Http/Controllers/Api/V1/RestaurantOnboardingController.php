<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Audit\AuditRecorder;
use App\Enums\RestaurantOnboardingStatus;
use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SubmitRestaurantOnboardingRequest;
use App\Http\Resources\RestaurantOnboardingResource;
use App\Models\Restaurant;
use App\Models\User;
use App\Subscriptions\SubscriptionService;
use App\Support\RestaurantSlug;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Onboarding restaurateur (ticket #60, ADR-027).
 *
 * Le restaurant est toujours celui du compte connecté : aucune route ne prend
 * un identifiant de restaurant, donc aucun IDOR possible. Un compte ne peut
 * soumettre qu'une fiche (lot 3 : un compte, un restaurant).
 */
final class RestaurantOnboardingController extends Controller
{
    use AbortsWithErrorCode;

    public function __construct(
        private readonly AuditRecorder $audit,
        private readonly SubscriptionService $subscriptions,
    ) {}

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $user->restaurants()->orderBy('id')->first();

        if ($restaurant !== null && ! Gate::forUser($user)->allows('viewOnboarding', $restaurant)) {
            $this->abortForbidden();
        }

        return response()->json([
            'restaurant' => $restaurant === null
                ? null
                : new RestaurantOnboardingResource($restaurant),
        ]);
    }

    public function store(SubmitRestaurantOnboardingRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('submitOnboarding', Restaurant::class)) {
            $this->abortForbidden();
        }

        $data = $request->validated();
        $attempts = 0;

        // Le slug est calculé puis inséré : deux comptes qui soumettent le
        // même nom au même instant peuvent viser la même valeur. Une
        // collision sur l'index unique rejoue la transaction, qui verra la
        // fiche gagnante et choisira le suffixe suivant.
        do {
            try {
                $restaurant = DB::transaction(function () use ($user, $data): Restaurant {
                    // Verrou du compte : deux soumissions simultanées ne
                    // peuvent pas créer deux fiches pour le même restaurateur.
                    User::whereKey($user->getKey())->lockForUpdate()->first();

                    if ($user->restaurants()->exists()) {
                        $this->abortWithErrorCode(
                            'ONBOARDING_ALREADY_SUBMITTED',
                            'Une fiche restaurant existe déjà pour ce compte.',
                            409,
                        );
                    }

                    $restaurant = new Restaurant([
                        'name' => $data['name'],
                        'description' => $data['description'] ?? null,
                        'phone' => $data['phone'],
                        'email' => $data['email'] ?? null,
                        'address' => $data['address'],
                        'city' => $data['city'],
                        'country' => 'BJ',
                        'cuisine_type' => $data['cuisine_type'],
                        'price_range' => $data['price_range'] ?? null,
                    ]);

                    $restaurant->owner_id = $user->id;
                    $restaurant->slug = RestaurantSlug::fromName($data['name']);
                    $restaurant->is_active = true;
                    $restaurant->is_verified = false;
                    $restaurant->onboarding_status = RestaurantOnboardingStatus::Pending;
                    $restaurant->onboarding_reason = null;
                    $restaurant->save();

                    if (isset($data['lat'], $data['lng'])) {
                        DB::statement(
                            'UPDATE restaurants SET location = ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography WHERE id = ?',
                            [(float) $data['lng'], (float) $data['lat'], $restaurant->id],
                        );
                    }

                    // Plan gratuit dès la création (ticket #85, ADR-033) :
                    // une fiche neuve n'attend pas le premier affichage du
                    // tableau de bord pour avoir son abonnement.
                    $this->subscriptions->ensureFree($restaurant);

                    return $restaurant;
                });

                break;
            } catch (QueryException $exception) {
                if (! $this->isSlugCollision($exception) || ++$attempts >= 3) {
                    throw $exception;
                }
            }
        } while (true);

        $this->audit->restaurantOnboardingSubmitted($restaurant);

        return response()->json([
            'restaurant' => new RestaurantOnboardingResource($restaurant->fresh()),
        ], 201);
    }

    /**
     * Collision sur l'index unique `restaurants_slug_unique`.
     *
     * PostgreSQL renvoie SQLSTATE 23505. Toute autre erreur de requête est
     * remontée telle quelle : seuls les doublons de slug sont rejoués.
     */
    private function isSlugCollision(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505'
            && str_contains($exception->getMessage(), 'restaurants_slug_unique');
    }
}
