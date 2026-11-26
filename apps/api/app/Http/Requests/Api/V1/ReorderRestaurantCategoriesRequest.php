<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Réordonnancement complet des catégories (ticket #62).
 *
 * La liste doit décrire exactement les catégories actives du restaurant, dans
 * l'ordre voulu. Un identifiant étranger ou une liste partielle est refusé.
 */
class ReorderRestaurantCategoriesRequest extends FormRequest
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
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ids.required' => 'La liste ordonnée des catégories est obligatoire.',
            'ids.array' => 'La liste ordonnée des catégories est invalide.',
            'ids.min' => 'La liste ordonnée des catégories est vide.',
            'ids.max' => 'La liste ordonnée des catégories est trop longue.',
            'ids.*.integer' => 'Chaque catégorie doit être identifiée par un entier.',
            'ids.*.distinct' => 'Une catégorie ne peut apparaître qu\'une fois.',
        ];
    }
}
