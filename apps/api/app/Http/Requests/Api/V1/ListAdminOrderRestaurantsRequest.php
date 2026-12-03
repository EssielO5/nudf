<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Options du filtre restaurant du back-office des commandes (ticket #75).
 *
 * La réponse ne porte que `id` et `name`, mais elle reste bornée : la
 * recherche `q` est plafonnée en longueur et `limit` ne peut pas transformer
 * l'écran en export de tout l'annuaire. Au-delà de la limite, l'écran propose une
 * recherche (#80) et `restaurant_id` garde la fiche sélectionnée dans la liste.
 */
class ListAdminOrderRestaurantsRequest extends FormRequest
{
    public const DEFAULT_LIMIT = 100;

    public const MAX_LIMIT = 500;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $q = $this->input('q');

        if (is_string($q)) {
            $this->merge(['q' => trim($q)]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            'restaurant_id' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ];
    }

    public function search(): ?string
    {
        $q = $this->input('q');

        return is_string($q) && $q !== '' ? $q : null;
    }

    public function selectedRestaurantId(): ?int
    {
        $id = $this->input('restaurant_id');

        return is_numeric($id) ? (int) $id : null;
    }

    public function limit(): int
    {
        return $this->integer('limit', self::DEFAULT_LIMIT);
    }
}
