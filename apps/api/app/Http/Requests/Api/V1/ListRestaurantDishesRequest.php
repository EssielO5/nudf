<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Lecture paginée des plats du restaurateur (ticket #62).
 *
 * Le plafond de pagination protège la base et la réponse. `category_id`
 * reste un filtre d'affichage, jamais une autorisation.
 */
class ListRestaurantDishesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category_id.integer' => 'La catégorie est invalide.',
            'category_id.min' => 'La catégorie est invalide.',
            'page.integer' => 'La page doit être un entier.',
            'page.min' => 'La page doit être supérieure ou égale à 1.',
            'page.max' => 'La page dépasse la limite autorisée.',
            'per_page.integer' => 'Le nombre par page doit être un entier.',
            'per_page.min' => 'Le nombre par page doit être supérieur ou égal à 1.',
            'per_page.max' => 'Le nombre par page ne peut pas dépasser 100.',
        ];
    }

    public function perPage(): int
    {
        $perPage = $this->integer('per_page');

        return $perPage > 0 ? $perPage : 30;
    }
}
