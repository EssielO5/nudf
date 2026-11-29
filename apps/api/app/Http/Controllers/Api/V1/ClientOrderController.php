<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ClientCancelOrderRequest;
use App\Http\Requests\Api\V1\ClientOrderIndexRequest;
use App\Http\Requests\Api\V1\PlaceOrderRequest;
use App\Http\Resources\OrderResource;
use App\Http\Resources\RefundResource;
use App\Models\Order;
use App\Models\User;
use App\Orders\OrderLifecycle;
use App\Orders\OrderPlacer;
use App\Orders\OrderRejected;
use App\Support\PaginationMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Commandes du compte client (ticket #74, ADR-030).
 *
 * La cible est toujours la session : aucune route ne porte de `client_id`.
 * Une commande d'un autre client ou une commande invitée répond le même 404
 * `ORDER_NOT_FOUND`, sans révéler son existence. La Policy `OrderPolicy` est
 * la seconde barrière. Le contrat de création reste celui d'ADR-028 : le
 * serveur recalcule les montants et refuse tout champ serveur.
 */
final class ClientOrderController extends Controller
{
    use AbortsWithErrorCode;

    public function __construct(
        private readonly OrderPlacer $placer,
        private readonly OrderLifecycle $lifecycle,
    ) {}

    public function index(ClientOrderIndexRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $orders = Order::query()
            ->where('client_id', $user->getKey())
            ->with(['restaurant', 'items', 'statusEvents', 'latestPayment', 'refunds'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', ClientOrderIndexRequest::DEFAULT_PER_PAGE))
            ->appends($request->query());

        return response()->json([
            'data' => OrderResource::collection($orders),
            'meta' => PaginationMeta::from($orders),
        ]);
    }

    public function show(Request $request, string $reference): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'order' => new OrderResource($this->findOwnedOrder($user, $reference)),
        ]);
    }

    public function store(PlaceOrderRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Gate::forUser($user)->allows('create', Order::class)) {
            $this->abortForbidden();
        }

        try {
            $result = $this->placer->place($request->validated(), $user);
        } catch (OrderRejected $rejection) {
            $this->abortWithErrorCode(
                $rejection->errorCode,
                $rejection->getMessage(),
                $rejection->status,
                $rejection->details,
            );
        }

        return response()->json(
            ['order' => new OrderResource($result['order'])],
            $result['replayed'] ? 200 : 201,
        );
    }

    public function cancel(ClientCancelOrderRequest $request, string $reference): JsonResponse
    {        /** @var User $user */
        $user = $request->user();
        $order = $this->findOwnedOrder($user, $reference);

        if (! Gate::forUser($user)->allows('cancelAsClient', $order)) {
            $this->abortForbidden();
        }

        try {
            $cancelled = $this->lifecycle->cancelByClient(
                $order,
                $request->input('reason') === null ? null : (string) $request->input('reason'),
                $user,
            );
        } catch (OrderRejected $rejection) {
            $this->abortWithErrorCode(
                $rejection->errorCode,
                $rejection->getMessage(),
                $rejection->status,
                $rejection->details,
            );
        }

        return response()->json(['order' => new OrderResource($cancelled)]);
    }

    /**
     * Statut des remboursements d'une commande du compte (ticket #84).
     *
     * La commande est d'abord résolue sous le `client_id` de la session : une
     * commande d'un autre client ou une commande invitée répond 404. La
     * réponse ne contient que les champs visibles du client.
     */
    public function refunds(Request $request, string $reference): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $order = $this->findOwnedOrder($user, $reference);

        return response()->json([
            'data' => RefundResource::collection($order->refunds()->get()),
        ]);
    }

    private function findOwnedOrder(User $user, string $reference): Order
    {
        $order = Order::query()
            ->where('client_id', $user->getKey())
            ->where('reference', Str::upper(trim($reference)))
            ->with(['restaurant', 'items', 'statusEvents', 'latestPayment', 'refunds'])
            ->first();

        if ($order === null) {
            $this->abortWithErrorCode('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        if (! Gate::forUser($user)->allows('view', $order)) {
            $this->abortForbidden();
        }

        return $order;
    }
}
