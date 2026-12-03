<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Audit\AuditRecorder;
use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAdminErrorEventsRequest;
use App\Http\Resources\AdminErrorEventResource;
use App\Models\ErrorEvent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/**
 * Écran admin du journal d'erreurs, en lecture seule (ticket #58, ADR-022).
 *
 * Aucune route n'écrit ni ne supprime : l'écriture reste au système
 * (`ErrorRecorder`) et la purge à `errors:prune`. La liste et le détail
 * masquent `request` et `trace` ; la route `reveal` est la seule à les rendre,
 * et l'audit est écrit avant la réponse. Le middleware `role:admin` et
 * `ErrorEventPolicy` sont deux barrières distinctes.
 */
final class AdminErrorEventController extends Controller
{
    use AbortsWithErrorCode;

    public function __construct(private readonly AuditRecorder $audit) {}

    public function index(ListAdminErrorEventsRequest $request): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();

        if (! Gate::forUser($admin)->allows('viewAny', ErrorEvent::class)) {
            $this->abortForbidden();
        }

        // Ni `request` ni `trace` ne sont chargés : la liste reçoit seulement
        // leur présence.
        $query = ErrorEvent::query()
            ->select([
                'id', 'level', 'type', 'exception', 'message', 'file', 'line', 'url',
                'user_id', 'request_id', 'fingerprint', 'occurred_at',
            ])
            ->selectRaw('(request IS NOT NULL) AS has_request')
            ->selectRaw('(trace IS NOT NULL) AS has_trace');

        if ($request->level() !== null) {
            $query->where('level', $request->level());
        }

        if ($request->type() !== null) {
            $query->where('type', $request->type());
        }

        if ($request->requestId() !== null) {
            $query->where('request_id', $request->requestId());
        }

        $search = $request->search();

        if ($search !== null) {
            // Les jokers saisis restent du texte, pas un moyen d'élargir la
            // requête.
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $like = '%'.$escaped.'%';
            $query->where(static function ($inner) use ($like): void {
                $inner->whereRaw("message ILIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("type ILIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("coalesce(url, '') ILIKE ? ESCAPE '\\'", [$like]);
            });
        }

        // Comparaisons directes sur `occurred_at` pour garder l'index.
        if ($request->from() !== null) {
            $query->where('occurred_at', '>=', Carbon::parse($request->from())->startOfDay());
        }

        if ($request->to() !== null) {
            $query->where('occurred_at', '<', Carbon::parse($request->to())->addDay()->startOfDay());
        }

        $events = $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->appends($request->query());

        $this->audit->adminErrorEventsListed($admin, $request->appliedFilterNames());

        return response()->json([
            'data' => AdminErrorEventResource::collection($events),
            'meta' => [
                'current_page' => $events->currentPage(),
                'total' => $events->total(),
                'per_page' => $events->perPage(),
                'last_page' => $events->lastPage(),
                'prev' => $events->previousPageUrl(),
                'next' => $events->nextPageUrl(),
            ],
        ]);
    }

    public function show(Request $request, int $errorEvent): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $model = $this->findEvent($admin, $errorEvent);

        $this->audit->adminErrorEventViewed($admin, $model);

        return response()->json([
            'error_event' => new AdminErrorEventResource($model, true),
        ]);
    }

    public function reveal(Request $request, int $errorEvent): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $model = $this->findEvent($admin, $errorEvent);

        if (! Gate::forUser($admin)->allows('reveal', $model)) {
            $this->abortForbidden();
        }

        // La preuve est écrite avant la réponse : si l'audit échoue, rien
        // n'est révélé.
        $this->audit->adminErrorEventRevealed($admin, $model, ['request', 'trace']);

        return response()->json([
            'error_event' => new AdminErrorEventResource($model, true, true),
        ]);
    }

    private function findEvent(User $admin, int $id): ErrorEvent
    {
        // Policy d'abord : un non admin reçoit 403 sans que l'existence de la
        // ligne soit sondée (pas de dépendance au seul middleware).
        if (! Gate::forUser($admin)->allows('viewAny', ErrorEvent::class)) {
            $this->abortForbidden();
        }

        $event = ErrorEvent::query()->find($id);

        if ($event === null) {
            $this->abortWithErrorCode('ERROR_EVENT_NOT_FOUND', 'Erreur introuvable.', 404);
        }

        if (! Gate::forUser($admin)->allows('view', $event)) {
            $this->abortForbidden();
        }

        return $event;
    }
}
