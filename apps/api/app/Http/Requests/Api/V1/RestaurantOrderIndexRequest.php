<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtres de la liste des commandes du restaurant (ticket #73).
 */
class RestaurantOrderIndexRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    public const MAX_PAGE = 10_000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $toRules = ['nullable', 'date_format:Y-m-d'];

        // La borne finale ne se compare au début que si celui-ci est fourni :
        // une règle `after_or_equal:from` seule échouerait sans ce champ.
        if ($this->filled('from')) {
            $toRules[] = 'after_or_equal:from';
        }

        return [
            'status' => [
                'nullable',
                'string',
                Rule::in(['pending', 'confirmed', 'preparing', 'ready', 'delivered', 'cancelled']),
            ],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => $toRules,
            'page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PAGE],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }
}
