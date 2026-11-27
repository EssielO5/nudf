<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Avancement d'une commande acceptée (ticket #73).
 *
 * L'acceptation, le refus et l'annulation ont leurs routes dédiées ; cette
 * requête ne porte que l'avancement séquentiel en préparation, prête puis
 * terminée. Le serveur reste seul juge de la validité de la transition.
 */
class TransitionOrderRequest extends FormRequest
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
            'status' => ['required', 'string', Rule::in(['preparing', 'ready', 'delivered'])],
        ];
    }
}
