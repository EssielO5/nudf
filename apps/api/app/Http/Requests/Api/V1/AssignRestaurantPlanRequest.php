<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Concerns\RejectsCardData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Assignation d'un plan à un restaurant (ticket #85, ADR-033).
 *
 * Le corps ne porte qu'un code de plan. Le prix, la devise, le nom et toute
 * donnée de paiement ou carte sont interdits : le serveur relit toujours le
 * plan en base.
 */
class AssignRestaurantPlanRequest extends FormRequest
{
    use RejectsCardData;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $plan = $this->input('plan');

        if (is_string($plan)) {
            $this->merge(['plan' => Str::lower(trim($plan))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/'],
            'price' => ['prohibited'],
            'currency' => ['prohibited'],
            'name' => ['prohibited'],
            'payment_id' => ['prohibited'],
            'provider_reference' => ['prohibited'],
            ...$this->cardFieldRules(),
        ];
    }
}
