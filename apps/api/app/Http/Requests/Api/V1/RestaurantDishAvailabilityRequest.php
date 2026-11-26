<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Bascule explicite de disponibilité d'un plat (ticket #62).
 *
 * La valeur est envoyée par le client, jamais devinée : un rejeu de requête
 * laisse le plat dans l'état demandé.
 */
class RestaurantDishAvailabilityRequest extends FormRequest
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
            'is_available' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'is_available.required' => 'L\'état de disponibilité est obligatoire.',
            'is_available.boolean' => 'La disponibilité doit être vraie ou fausse.',
        ];
    }
}
