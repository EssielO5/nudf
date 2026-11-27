<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtres du back-office admin des commandes (ticket #75).
 *
 * Le statut est une liste fermée, le restaurant doit exister et la période est
 * bornée à deux dates du calendrier. La pagination est plafonnée pour qu'une
 * liste de support ne devienne pas un export non borné.
 */
class ListAdminOrdersRequest extends FormRequest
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
            'restaurant_id' => ['nullable', 'integer', 'min:1', 'exists:restaurants,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => $toRules,
            'page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PAGE],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }

    public function status(): ?string
    {
        return $this->stringOrNull('status');
    }

    public function restaurantId(): ?int
    {
        $restaurantId = $this->input('restaurant_id');

        return $restaurantId === null || $restaurantId === ''
            ? null
            : (int) $restaurantId;
    }

    public function from(): ?string
    {
        return $this->stringOrNull('from');
    }

    public function to(): ?string
    {
        return $this->stringOrNull('to');
    }

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }

    private function stringOrNull(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
