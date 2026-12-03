<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Liste admin des restaurants à valider (ticket #60).
 *
 * Les statuts sont une liste fermée. La recherche `q` porte sur le nom et
 * reste bornée en longueur : aucune expression SQL n'est construite depuis
 * l'entrée.
 */
class ListAdminRestaurantsRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 100;

    public const MAX_PAGE = 10_000;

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
            'onboarding_status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'suspended'])],
            'city' => ['nullable', 'string', 'max:120'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PAGE],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }

    public function status(): ?string
    {
        $status = $this->input('onboarding_status');

        return is_string($status) && $status !== '' ? $status : null;
    }

    public function search(): ?string
    {
        $q = $this->input('q');

        return is_string($q) && $q !== '' ? $q : null;
    }

    /**
     * Noms des filtres appliqués, triés : seule trace de la lecture (#66).
     *
     * @return list<string>
     */
    public function appliedFilterNames(): array
    {
        $names = array_values(array_filter(
            ['city', 'onboarding_status', 'q'],
            function (string $key): bool {
                $value = $this->input($key);

                return is_string($value) && $value !== '';
            },
        ));

        sort($names);

        return $names;
    }

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }
}
