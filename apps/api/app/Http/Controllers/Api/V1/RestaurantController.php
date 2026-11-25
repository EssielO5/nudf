<?php

namespace App\Http\Controllers\Api\V1;

use App\Analytics\AnalyticsRecorder;
use App\Http\Controllers\Concerns\ResolvesRestaurant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ClickRequest;
use App\Http\Requests\Api\V1\ListRestaurantsRequest;
use App\Http\Resources\MenuAssembler;
use App\Http\Resources\RestaurantResource;
use App\Models\Restaurant;
use App\QueryBuilder\Sorts\DistanceSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class RestaurantController extends Controller
{
    use ResolvesRestaurant;

    public function __construct(private readonly AnalyticsRecorder $analytics) {}

    public function index(ListRestaurantsRequest $request): JsonResponse
    {
        $geo = $request->hasGeo();

        $base = Restaurant::query()
            ->where('is_active', true)
            ->where('onboarding_status', 'approved');

        if ($geo) {
            $point = sprintf('POINT(%F %F)', (float) $request->input('lng'), (float) $request->input('lat'));
            $base->selectRaw('restaurants.*, ST_Distance(location, ST_GeogFromText(?)) AS distance_m', [$point])
                ->whereRaw('ST_DWithin(location, ST_GeogFromText(?), ?)', [$point, (int) $request->input('radius')]);
        }

        // Filtre « menus à jour » (ADR-010) : vérifié il y a ≤ 7 jours.
        if (filter_var($request->input('fresh', false), FILTER_VALIDATE_BOOLEAN)) {
            $base->whereNotNull('menu_updated_at')
                ->where('menu_updated_at', '>=', now()->subDays(7));
        }

        $sorts = [
            AllowedSort::field('rating', 'rating_average'),
            AllowedSort::field('name', 'name'),
        ];

        if ($geo) {
            $sorts[] = AllowedSort::custom('distance', new DistanceSort(
                (float) $request->input('lng'),
                (float) $request->input('lat')
            ));
        }

        // Tri par défaut (Spatie ne résout defaultSort() que vers des
        // colonnes - les tris customs exigent un tri explicite) : distance
        // si geo, note moyenne puis nom sinon. Appliqué seulement sans ?sort= .
        if ($request->input('sort') === null) {
            if ($geo) {
                $point = sprintf('POINT(%F %F)', (float) $request->input('lng'), (float) $request->input('lat'));
                $base->orderByRaw('ST_Distance(location, ST_GeogFromText(?)) ASC', [$point]);
            } else {
                $base->orderByDesc('rating_average')->orderBy('name');
            }
        }

        // Le QueryBuilder doit lire le FormRequest (params nus traduits dans
        // `filter[]`), pas la requête globale : un GET sans Content-Type JSON
        // ne partage pas ses bags avec la requête du noyau (régression
        // 2026-10-31, filtrée seulement pour les requêtes JSON avant).
        $query = QueryBuilder::for($base, $request)
            ->allowedFilters(
                AllowedFilter::exact('cuisine_type'),
                AllowedFilter::exact('price_range'),
                AllowedFilter::exact('city'),
                AllowedFilter::callback('is_verified', fn ($query, $value) => $query->where('is_verified', filter_var($value, FILTER_VALIDATE_BOOLEAN))),
            )
            ->allowedSorts(...$sorts);

        // Départage déterministe (#46) : à valeurs égales, l'id tranche
        // toujours. Sans lui, PostgreSQL peut changer l'ordre entre deux
        // requêtes identiques, ce qui casse pagination et indexation.
        $query->orderBy('restaurants.id');

        // Plafond validé en amont (ListRestaurantsRequest) : 1..100, défaut 15.
        $restaurants = $query
            ->paginate($request->integer('per_page', ListRestaurantsRequest::DEFAULT_PER_PAGE))
            ->appends($request->query());

        return response()->json([
            'data' => RestaurantResource::collection($restaurants),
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

    public function show(string $slug): JsonResponse
    {
        $restaurant = $this->findApprovedRestaurantOrFail($slug);

        // Compteur dénormalisé (ADR-013) et événement d'analyse (ticket #48)
        // dans une seule requête : le budget de requêtes de la fiche reste
        // inchangé, et `updated_at` n'est pas touché (une vue n'est pas une
        // modification).
        $restaurant->views_count = $this->analytics->viewed($restaurant);

        return response()->json([
            'restaurant' => new RestaurantResource($restaurant),
        ]);
    }

    public function click(ClickRequest $request, string $slug): JsonResponse
    {
        $restaurant = $this->findApprovedRestaurantOrFail($slug);

        $this->analytics->contactClicked($restaurant, $request->string('target')->toString());

        return response()->json(['ok' => true]);
    }

    public function menu(Request $request, string $slug): JsonResponse
    {
        $restaurant = $this->findApprovedRestaurantOrFail($slug);

        return response()->json([
            'categories' => MenuAssembler::forPublic($restaurant, $request),
        ]);
    }
}
