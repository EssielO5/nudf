<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CancelGuestOrderRequest;
use App\Http\Requests\Api\V1\PlaceOrderRequest;
use App\Http\Requests\Api\V1\TrackOrderRequest;
use App\Http\Resources\OrderResource;
use App\Orders\OrderLifecycle;
use App\Orders\OrderPlacer;
use App\Orders\OrderRejected;
use Illuminate\Http\JsonResponse;

/**
 * Commandes invitées publiques (tickets #72 et #73, ADR-028).
 *
 * Routes stateless, sans compte ni session. La création est protégée par la
 * validation, le recalcul serveur et une clé d'idempotence ; la lecture et
 * l'annulation exigent la référence et le téléphone du client. Aucune réponse
 * ne porte d'identifiant interne ni de téléphone en clair.
 */
final class OrderController extends Controller
{
    use AbortsWithErrorCode;

    public function __construct(
        private readonly OrderPlacer $placer,
        private readonly OrderLifecycle $lifecycle,
    ) {}

    public function store(PlaceOrderRequest $request): JsonResponse
    {
        try {
            $result = $this->placer->place($request->validated());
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

    public function track(TrackOrderRequest $request): JsonResponse
    {
        $order = $this->placer->track(
            (string) $request->input('reference'),
            (string) $request->input('phone'),
        );

        if ($order === null) {
            $this->abortWithErrorCode('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        return response()->json([
            'order' => new OrderResource($order),
        ]);
    }

    public function cancel(CancelGuestOrderRequest $request): JsonResponse
    {
        $order = $this->placer->track(
            (string) $request->input('reference'),
            (string) $request->input('phone'),
        );

        if ($order === null) {
            $this->abortWithErrorCode('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        try {
            $cancelled = $this->lifecycle->cancelByClient(
                $order,
                $request->input('reason') === null ? null : (string) $request->input('reason'),
            );
        } catch (OrderRejected $rejection) {
            $this->abortWithErrorCode(
                $rejection->errorCode,
                $rejection->getMessage(),
                $rejection->status,
                $rejection->details,
            );
        }

        return response()->json([
            'order' => new OrderResource($cancelled),
        ]);
    }
}
