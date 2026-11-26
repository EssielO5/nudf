<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Création d'une catégorie de menu (ticket #62).
 *
 * Le restaurant est déterminé par le compte connecté et l'ordre d'affichage
 * par défaut est calculé côté serveur. Les champs de propriété et de date
 * restent interdits plutôt que silencieusement ignorés.
 */
class StoreRestaurantCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['name', 'description'] as $field) {
            if (! $this->has($field)) {
                continue;
            }

            $value = $this->input($field);
            $this->merge([$field => is_string($value) ? trim($value) : $value]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'display_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'id' => ['prohibited'],
            'restaurant_id' => ['prohibited'],
            'deleted_at' => ['prohibited'],
            'created_at' => ['prohibited'],
            'updated_at' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Le nom de la catégorie est obligatoire.',
            'name.min' => 'Le nom de la catégorie doit contenir au moins 2 caractères.',
            'name.max' => 'Le nom de la catégorie ne peut pas dépasser 120 caractères.',
            'description.max' => 'La description ne peut pas dépasser 2000 caractères.',
            'display_order.integer' => 'L\'ordre d\'affichage doit être un entier.',
            'display_order.min' => 'L\'ordre d\'affichage ne peut pas être négatif.',
            'id.prohibited' => 'L\'identifiant est déterminé par le serveur.',
            'restaurant_id.prohibited' => 'Le restaurant est déterminé par le compte connecté.',
            'deleted_at.prohibited' => 'La suppression est déterminée par le serveur.',
            'created_at.prohibited' => 'La date de création est déterminée par le serveur.',
            'updated_at.prohibited' => 'La date de mise à jour est déterminée par le serveur.',
        ];
    }
}
