<?php

namespace App\Http\Requests\Api\V1;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListRestaurantsRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 100;

    /**
     * Borne métier et de défense en profondeur (#47) : au-delà, l'OFFSET
     * devient inutilement coûteux et, aux valeurs extrêmes, il déborde en
     * page 1. 10 000 pages de 100 lignes dépassent tout catalogue local.
     */
    public const MAX_PAGE = 10_000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('lat') && $this->filled('lng')) {
            $this->mergeIfMissing(['radius' => 5000]);
        }

        // Contrat public = params nus (?cuisine_type=) ; Spatie lit ?filter[]=.
        // Traduction interne (un éventuel bag `filter` client est ignoré :
        // seuls les 4 filtres whitelistés du contrôleur existent).
        $this->offsetUnset('filter');

        $filters = [];
        foreach (['cuisine_type', 'price_range', 'city', 'is_verified'] as $key) {
            if ($this->filled($key)) {
                $filters[$key] = $this->input($key);
            }
        }

        if ($filters !== []) {
            $this->merge(['filter' => $filters]);
        }
    }

    public function hasGeo(): bool
    {
        return $this->filled('lat') && $this->filled('lng');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $hasGeo = $this->hasGeo();

        return [
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'radius' => ['nullable', 'integer', 'min:100', 'max:50000'],
            'cuisine_type' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:120'],
            'fresh' => ['nullable', 'boolean'],
            'price_range' => ['nullable', Rule::in(['1', '2', '3', '4'])],
            'is_verified' => ['nullable', 'boolean'],
            'sort' => [
                'nullable',
                'string',
                'regex:/^-?(rating|name|distance)(,-?(rating|name|distance))*$/',
                function (string $attribute, mixed $value, Closure $fail) use ($hasGeo): void {
                    if (str_contains((string) $value, 'distance') && ! $hasGeo) {
                        $fail('Le tri par distance exige lat et lng.');
                    }
                },
            ],
            'page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PAGE],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }
}
