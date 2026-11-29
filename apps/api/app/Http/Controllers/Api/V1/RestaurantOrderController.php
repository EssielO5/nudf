<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Concerns\ResolvesOwnedRestaurant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RejectOrderRequest;
use App\Http\Requests\Api\V1\RestaurantCancelOrderRequest;
use App\Http\Requests\Api\V1\RestaurantOrderIndexRequest;
use App\Http\Requests\Api\V1\TransitionOrderRequest;
use App\Http\Resources\RestaurantOrderResource;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Orders\OrderLifecycle;
use App\Orders\OrderRejected;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Commandes du restaurant connecté (ticket #73, ADR-028).
 *
 * Aucune route ne porte d'identifiant de restaurant : la cible est toujours la
 * fiche du compte. Une commande d'un autre restaurant répond 404, jamais 403,
 * pour ne pas révéler son existence. La Policy `OrderPolicy` reste une seconde
 * barrière, et `OrderLifecycle` valide chaque transition côté serveur.
 */
final class RestaurantOrderController extends Controller
{
    use AbortsWithErrorCode;
    use ResolvesOwnedRestaurant;

    public function __construct(private readonly OrderLifecycle $lifecycle) {}

    public function index(RestaurantOrderIndexRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewOrders', Restaurant::class);

        $query = Order::query()
            ->where('restaurant_id', $restaurant->id)
            ->visibleToRestaurant()
            ->with(['restaurant', 'items', 'statusEvents', 'latestPayment']);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        if ($request->filled('from')) {
            $query->whereDate('created_at', '>=', (string) $request->input('from'));
        }

        if ($request->filled('to')) {
            $query->whereDate('created_at', '<=', (string) $request->input('to'));
        }

        $orders = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', RestaurantOrderIndexRequest::DEFAULT_PER_PAGE))
            ->appends($request->query());

        return response()->json([
            'data' => RestaurantOrderResource::collection($orders),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'total' => $orders->total(),
                'per_page' => $orders->perPage(),
                'last_page' => $orders->lastPage(),
                'prev' => $orders->previousPageUrl(),
                'next' => $orders->nextPageUrl(),
            ],
        ]);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'order' => new RestaurantOrderResource($this->findOrder($user, $order)),
        ]);
    }

    public function accept(Request $request, int $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->runAction(
            $user,
            $order,
            fn (Order $model): Order => $this->lifecycle->accept($model, $user),
        );
    }

    public function reject(RejectOrderRequest $request, int $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reason = (string) $request->input('reason');

        return $this->runAction(
            $user,
            $order,
            fn (Order $model): Order => $this->lifecycle->reject($model, $user, $reason),
        );
    }

    public function transition(TransitionOrderRequest $request, int $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $status = (string) $request->input('status');

        return $this->runAction(
            $user,
            $order,
            fn (Order $model): Order => $this->lifecycle->transition($model, $user, $status),
        );
    }

    public function cancel(RestaurantCancelOrderRequest $request, int $order): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $reason = (string) $request->input('reason');

        return $this->runAction(
            $user,
            $order,
            fn (Order $model): Order => $this->lifecycle->cancelByRestaurant($model, $user, $reason),
        );
    }

    /**
     * @param  callable(Order): Order  $action
     */
    private function runAction(User $user, int $orderId, callable $action): JsonResponse
    {
        $order = $this->findOrder($user, $orderId);

        if (! Gate::forUser($user)->allows('updateStatus', $order)) {
            $this->abortForbidden();
        }

        try {
            $updated = $action($order);
        } catch (OrderRejected $rejection) {
            $this->abortWithErrorCode(
                $rejection->errorCode,
                $rejection->getMessage(),
                $rejection->status,
                $rejection->details,
            );
        }

        return response()->json([
            'order' => new RestaurantOrderResource($updated),
        ]);
    }

    private function findOrder(User $user, int $orderId): Order
    {
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewOrders', Restaurant::class);

        $order = Order::query()
            ->where('restaurant_id', $restaurant->id)
            ->visibleToRestaurant()
            ->with(['restaurant', 'items', 'statusEvents', 'latestPayment'])
            ->find($orderId);

        if ($order === null) {
            $this->abortWithErrorCode('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        if (! Gate::forUser($user)->allows('view', $order)) {
            $this->abortForbidden();
        }

        return $order;
    }
}
