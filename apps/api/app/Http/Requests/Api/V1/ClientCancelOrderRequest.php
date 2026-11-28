<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Rules\NoControlCharacters;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Annulation d'une commande du compte client (ticket #74).
 *
 * La référence est dans l'URL et le compte vient de la session : le corps ne
 * porte qu'un motif facultatif, jamais un identifiant utilisateur.
 */
class ClientCancelOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('reason');

        if (is_string($reason)) {
            $this->merge(['reason' => trim($reason)]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'min:3', 'max:500', new NoControlCharacters],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.min' => 'Le motif de l\'annulation doit contenir au moins 3 caractères.',
            'reason.max' => 'Le motif de l\'annulation ne peut pas dépasser 500 caractères.',
        ];
    }
}
