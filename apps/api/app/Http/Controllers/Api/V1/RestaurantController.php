<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ClickRequest;
use App\Http\Requests\Api\V1\ListRestaurantsRequest;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\DishResource;
use App\Http\Resources\RestaurantResource;
use App\Models\Restaurant;
use App\QueryBuilder\Sorts\DistanceSort;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

class RestaurantController extends Controller
{
    public function index(ListRestaurantsRequest $request): JsonResponse
    {
        $geo = $request->hasGeo();

        $base = Restaurant::query()->where('is_active', true);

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
        // si geo, note moyenne sinon. Appliqué seulement sans ?sort= .
        if ($request->input('sort') === null) {
            if ($geo) {
                $point = sprintf('POINT(%F %F)', (float) $request->input('lng'), (float) $request->input('lat'));
                $base->orderByRaw('ST_Distance(location, ST_GeogFromText(?)) ASC', [$point]);
            } else {
                $base->orderByDesc('rating_average');
            }
        }

        // Le QueryBuilder doit lire le FormRequest (params nus traduits dans
        // `filter[]`), pas la requête globale : un GET sans Content-Type JSON
        // ne partage pas ses bags avec la requête du noyau (régression
        // 2026-10-31, filtrée seulement pour les requêtes JSON avant).
        $restaurants = QueryBuilder::for($base, $request)
            ->allowedFilters(
                AllowedFilter::exact('cuisine_type'),
                AllowedFilter::exact('price_range'),
                AllowedFilter::exact('city'),
                AllowedFilter::callback('is_verified', fn ($query, $value) => $query->where('is_verified', filter_var($value, FILTER_VALIDATE_BOOLEAN))),
            )
            ->allowedSorts(...$sorts)
            ->paginate((int) $request->input('per_page', 15))
            ->appends($request->query());

        return response()->json([
            'data' => RestaurantResource::collection($restaurants),
            'meta' => [
                'current_page' => $restaurants->currentPage(),
                'total' => $restaurants->total(),
                'per_page' => $restaurants->perPage(),
                'last_page' => $restaurants->lastPage(),
            ],
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $restaurant = $this->findActive($slug);

        // Compteur dénormalisé (ADR-013) : UPDATE direct, sans toucher
        // `updated_at` (une vue n'est pas une modification).
        DB::table('restaurants')->where('id', $restaurant->id)->increment('views_count');

        return response()->json([
            'restaurant' => new RestaurantResource($restaurant->refresh()),
        ]);
    }

    public function click(ClickRequest $request, string $slug): JsonResponse
    {
        $restaurant = $this->findActive($slug);

        DB::table('restaurants')->where('id', $restaurant->id)->increment('clicks_count');

        return response()->json(['ok' => true]);
    }

    public function menu(string $slug): JsonResponse
    {
        $categories = $this->findActive($slug)->categories()->with('dishes')->get();

        return response()->json([
            'categories' => $categories->map(fn ($category) => [
                'category' => new CategoryResource($category),
                'dishes' => DishResource::collection($category->dishes),
            ]),
        ]);
    }

    private function findActive(string $slug): Restaurant
    {
        $restaurant = Restaurant::where('slug', $slug)->first();

        if ($restaurant === null || ! $restaurant->is_active) {
            abort(response()->json([
                'error' => [
                    'code' => 'RESTAURANT_NOT_FOUND',
                    'message' => 'Restaurant introuvable.',
                    'details' => [],
                ],
            ], 404));
        }

        return $restaurant;
    }
}
