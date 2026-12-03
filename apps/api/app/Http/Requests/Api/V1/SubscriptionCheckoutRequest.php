<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Concerns\RejectsCardData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Souscription d'une offre en mode démo (ADR-035).
 *
 * Le corps ne porte qu'un code de plan : prix, devise, montant et toute
 * donnée de paiement ou carte sont interdits, le serveur relit le plan.
 */
class SubscriptionCheckoutRequest extends FormRequest
{
    use RejectsCardData;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $code = $this->input('plan_code');

        if (is_string($code)) {
            $this->merge(['plan_code' => Str::lower(trim($code))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'plan_code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9_-]+$/'],
            'price' => ['prohibited'],
            'amount' => ['prohibited'],
            'currency' => ['prohibited'],
            'name' => ['prohibited'],
            'payment_id' => ['prohibited'],
            'provider_reference' => ['prohibited'],
            ...$this->cardFieldRules(),
        ];
    }
}
