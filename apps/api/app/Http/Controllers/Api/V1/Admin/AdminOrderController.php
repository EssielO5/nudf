<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAdminOrderRestaurantsRequest;
use App\Http\Requests\Api\V1\ListAdminOrdersRequest;
use App\Http\Resources\AdminOrderResource;
use App\Http\Resources\AdminOrderSummaryResource;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * Back-office admin des commandes, en lecture seule (ticket #75).
 *
 * L'admin consulte la liste et le détail pour le support. Les coordonnées du
 * client sont masquées ; seule la route `reveal` les rend, avec une trace
 * d'audit. Aucune route de ce contrôleur ne change le statut d'une commande :
 * l'acceptation et la progression restent au restaurant (ADR-028).
 *
 * Le middleware `role:admin` et la Policy `OrderPolicy` sont deux barrières
 * distinctes : un client ou un restaurateur reçoit 403 sur chaque route.
 */
final class AdminOrderController extends Controller
{
    use AbortsWithErrorCode;

    public function __construct(private readonly AuditRecorder $audit) {}

    /**
     * Options du filtre restaurant, y compris les fiches supprimées.
     *
     * Une commande garde son restaurant même après suppression logique : la
     * liste peut donc afficher une commande dont la fiche n'apparaît plus dans
     * l'annuaire admin. Cette route bornée fournit uniquement `id` et `name`,
     * sans charger les contacts ni les PII de l'annuaire complet. `q` filtre
     * par nom et `limit` plafonne la réponse à 500 lignes.
     */
    public function restaurants(ListAdminOrderRestaurantsRequest $request): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        if (! Gate::forUser($admin)->allows('viewAnyAsAdmin', Order::class)) {
            $this->abortForbidden();
        }

        $query = Restaurant::withTrashed()->orderBy('name');

        $search = $request->search();
        $selectedId = $request->selectedRestaurantId();

        if ($search !== null) {
            // Même échappement que l'annuaire admin : les jokers saisis
            // restent du texte, pas un moyen d'élargir la requête.
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->whereRaw("name ILIKE ? ESCAPE '\\'", ['%'.$escaped.'%']);
        }

        if ($selectedId !== null) {
            $query->whereKeyNot($selectedId);
        }

        // La fiche déjà sélectionnée reste proposée en premier, hors recherche
        // et hors limite : sans elle, le filtre en cours serait invisible.
        $selected = $selectedId === null
            ? collect()
            : Restaurant::withTrashed()->whereKey($selectedId)->get(['id', 'name']);

        $restaurants = $selected
            ->concat($query->limit($request->limit())->get(['id', 'name']))
            ->map(static fn (Restaurant $restaurant): array => [
                'id' => (int) $restaurant->id,
                'name' => $restaurant->name,
            ])
            ->values()
            ->all();

        return response()->json(['data' => $restaurants]);
    }

    public function index(ListAdminOrdersRequest $request): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        if (! Gate::forUser($admin)->allows('viewAnyAsAdmin', Order::class)) {
            $this->abortForbidden();
        }

        $query = Order::query()->with([
            'restaurant' => static fn ($relation) => $relation->withTrashed(),
        ]);

        if ($request->status() !== null) {
            $query->where('status', $request->status());
        }

        if ($request->restaurantId() !== null) {
            $query->where('restaurant_id', $request->restaurantId());
        }

        // Bornes de journée en comparaison directe sur `created_at` : la
        // colonne reste indexable, contrairement à `whereDate()` qui la
        // transforme en expression.
        if ($request->from() !== null) {
            $query->where('created_at', '>=', Carbon::parse($request->from())->startOfDay());
        }

        if ($request->to() !== null) {
            $query->where(
                'created_at',
                '<',
                Carbon::parse($request->to())->addDay()->startOfDay(),
            );
        }

        $orders = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->appends($request->query());

        return response()->json([
            'data' => AdminOrderSummaryResource::collection($orders),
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
        /** @var User $admin */
        $admin = $request->user();
        $model = $this->findOrder($admin, $order);

        $this->audit->adminOrderViewed($admin, $model);

        return response()->json([
            'order' => new AdminOrderResource($model),
        ]);
    }

    public function reveal(Request $request, int $order): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $model = $this->findOrder($admin, $order);

        if (! Gate::forUser($admin)->allows('revealPersonalDataAsAdmin', $model)) {
            $this->abortForbidden();
        }

        // Une révélation est aussi un accès au détail : les deux traces
        // restent distinctes pour que le journal distingue « consulté » de
        // « coordonnées révélées ».
        $this->audit->adminOrderViewed($admin, $model);

        $this->audit->adminOrderPersonalDataRevealed(
            $admin,
            $model,
            $model->personalDataFields(),
        );

        return response()->json([
            'order' => new AdminOrderResource($model, true),
        ]);
    }

    private function findOrder(User $admin, int $orderId): Order
    {
        $order = Order::query()
            ->with([
                'restaurant' => static fn ($relation) => $relation->withTrashed(),
                'items',
                'statusEvents',
                'payments.refunds',
            ])
            ->find($orderId);

        if ($order === null) {
            $this->abortWithErrorCode('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        if (! Gate::forUser($admin)->allows('viewAsAdmin', $order)) {
            $this->abortForbidden();
        }

        return $order;
    }
}
