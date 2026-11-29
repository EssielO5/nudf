<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListSettlementsRequest;
use App\Http\Requests\Api\V1\StoreSettlementRequest;
use App\Http\Resources\SettlementResource;
use App\Models\Settlement;
use App\Models\User;
use App\Payments\SettlementRejected;
use App\Payments\SettlementService;
use App\Support\PaginationMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Reversements restaurant (ticket #84, ADR-019).
 *
 * L'admin enregistre un reversement sur une période : le serveur calcule le
 * brut depuis les paiements approuvés non reversés, les frais depuis la
 * configuration et le net. La liste reste une lecture de support.
 */
final class AdminSettlementController extends Controller
{
    use AbortsWithErrorCode;

    public function __construct(private readonly SettlementService $settlements) {}

    public function index(ListSettlementsRequest $request): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        if (! Gate::forUser($admin)->allows('viewAnyAsAdmin', Settlement::class)) {
            $this->abortForbidden();
        }

        $query = Settlement::query()->with('restaurant');

        if ($request->restaurantId() !== null) {
            $query->where('restaurant_id', $request->restaurantId());
        }

        $settlements = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->appends($request->query());

        return response()->json([
            'data' => SettlementResource::collection($settlements),
            'meta' => PaginationMeta::from($settlements),
        ]);
    }

    public function store(StoreSettlementRequest $request): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        if (! Gate::forUser($admin)->allows('record', Settlement::class)) {
            $this->abortForbidden();
        }

        try {
            $settlement = $this->settlements->record(
                $admin,
                (int) $request->input('restaurant_id'),
                (string) $request->input('period_start'),
                (string) $request->input('period_end'),
                $request->input('notes') === null ? null : (string) $request->input('notes'),
            );
        } catch (SettlementRejected $rejection) {
            $this->abortWithErrorCode(
                $rejection->errorCode,
                $rejection->getMessage(),
                $rejection->status,
                $rejection->details,
            );
        }

        $settlement->loadMissing('restaurant');

        return response()->json(
            ['settlement' => new SettlementResource($settlement)],
            201,
        );
    }
}
