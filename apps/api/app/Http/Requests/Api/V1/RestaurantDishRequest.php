<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Support\Allergens;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création ou mise à jour d'un plat (ticket #62).
 *
 * Le POST exige le nom et le prix ; le PUT reste partiel. Le restaurant, les
 * compteurs et les dates restent déterminés par le serveur. Les ingrédients
 * et les allergènes sont des listes de libellés courts, sans doublon.
 */
class RestaurantDishRequest extends FormRequest
{
    private const MAX_PRICE_CENTS = 100_000_000;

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

        foreach (['ingredients', 'allergens'] as $field) {
            if (! $this->has($field)) {
                continue;
            }

            $value = $this->input($field);

            if ($value === null) {
                $this->merge([$field => []]);

                continue;
            }

            if (! is_array($value)) {
                continue;
            }

            $normalized = [];

            foreach ($value as $item) {
                if (! is_string($item)) {
                    $normalized[] = $item;

                    continue;
                }

                $normalized[] = $field === 'allergens'
                    ? mb_strtolower(trim($item))
                    : trim($item);
            }

            $this->merge([$field => array_values(array_unique($normalized, SORT_REGULAR))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            // Un plat sans catégorie ne serait pas visible dans le menu
            // public : la catégorie est obligatoire à la création et ne peut
            // plus être retirée lors d'une mise à jour.
            'category_id' => [$creating ? 'required' : 'sometimes', 'required', 'integer', 'min:1'],
            'name' => [$creating ? 'required' : 'sometimes', 'required', 'string', 'min:2', 'max:180'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'price' => [
                $creating ? 'required' : 'sometimes',
                'required',
                'integer',
                'min:1',
                'max:'.self::MAX_PRICE_CENTS,
            ],
            'ingredients' => ['sometimes', 'array', 'max:30'],
            'ingredients.*' => ['string', 'min:1', 'max:80', 'distinct'],
            'allergens' => ['sometimes', 'array', 'max:15'],
            'allergens.*' => [
                'string',
                'min:2',
                'max:40',
                'distinct',
                Rule::in(Allergens::codes()),
            ],
            'is_available' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'preparation_time' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:240'],
            // Les photos de plats ont leur propre ticket (#63) : cette API
            // n'accepte pas encore d'URL fournie par le client.
            'image' => ['prohibited'],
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
            'category_id.required' => 'La catégorie du plat est obligatoire.',
            'category_id.integer' => 'La catégorie est invalide.',
            'name.required' => 'Le nom du plat est obligatoire.',
            'name.min' => 'Le nom du plat doit contenir au moins 2 caractères.',
            'name.max' => 'Le nom du plat ne peut pas dépasser 180 caractères.',
            'description.max' => 'La description ne peut pas dépasser 2000 caractères.',
            'price.required' => 'Le prix du plat est obligatoire.',
            'price.integer' => 'Le prix doit être un nombre entier de centimes.',
            'price.min' => 'Le prix doit être supérieur à zéro.',
            'price.max' => 'Le prix dépasse la limite autorisée.',
            'ingredients.array' => 'Les ingrédients doivent former une liste.',
            'ingredients.max' => 'La liste des ingrédients est trop longue.',
            'ingredients.*.string' => 'Chaque ingrédient doit être un texte.',
            'ingredients.*.min' => 'Un ingrédient ne peut pas être vide.',
            'ingredients.*.max' => 'Un ingrédient ne peut pas dépasser 80 caractères.',
            'ingredients.*.distinct' => 'Un ingrédient ne peut apparaître qu\'une fois.',
            'allergens.array' => 'Les allergènes doivent former une liste.',
            'allergens.max' => 'La liste des allergènes est trop longue.',
            'allergens.*.string' => 'Chaque allergène doit être un texte.',
            'allergens.*.min' => 'Un allergène doit contenir au moins 2 caractères.',
            'allergens.*.max' => 'Un allergène ne peut pas dépasser 40 caractères.',
            'allergens.*.distinct' => 'Un allergène ne peut apparaître qu\'une fois.',
            'allergens.*.in' => 'Code allergène inconnu. Utilisez un code de la liste standard.',
            'is_available.boolean' => 'La disponibilité doit être vraie ou fausse.',
            'is_featured.boolean' => 'La mise en avant doit être vraie ou fausse.',
            'preparation_time.integer' => 'Le temps de préparation doit être un entier.',
            'preparation_time.min' => 'Le temps de préparation doit être supérieur à zéro.',
            'preparation_time.max' => 'Le temps de préparation ne peut pas dépasser 240 minutes.',
            'image.prohibited' => 'La photo du plat est gérée séparément.',
            'id.prohibited' => 'L\'identifiant est déterminé par le serveur.',
            'restaurant_id.prohibited' => 'Le restaurant est déterminé par le compte connecté.',
            'deleted_at.prohibited' => 'La suppression est déterminée par le serveur.',
            'created_at.prohibited' => 'La date de création est déterminée par le serveur.',
            'updated_at.prohibited' => 'La date de mise à jour est déterminée par le serveur.',
        ];
    }
}
