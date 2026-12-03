<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtres de l'écran admin du journal d'erreurs (ticket #58).
 *
 * Niveau en liste fermée, texte de recherche plafonné, période bornée à deux
 * dates et pagination plafonnée : la liste ne devient pas un export non borné.
 */
class ListAdminErrorEventsRequest extends FormRequest
{
    public const DEFAULT_PER_PAGE = 20;

    public const MAX_PER_PAGE = 100;

    public const MAX_PAGE = 10_000;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['q', 'type', 'request_id'] as $key) {
            $value = $this->input($key);

            if (is_string($value)) {
                $this->merge([$key => trim($value)]);
            }
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $toRules = ['nullable', 'date_format:Y-m-d'];

        if ($this->filled('from')) {
            $toRules[] = 'after_or_equal:from';
        }

        return [
            'level' => ['nullable', 'string', Rule::in(['warning', 'error', 'critical'])],
            'type' => ['nullable', 'string', 'max:120'],
            'q' => ['nullable', 'string', 'max:200'],
            'request_id' => ['nullable', 'string', 'max:64'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => $toRules,
            'page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PAGE],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }

    public function level(): ?string
    {
        return $this->stringOrNull('level');
    }

    public function type(): ?string
    {
        return $this->stringOrNull('type');
    }

    public function search(): ?string
    {
        return $this->stringOrNull('q');
    }

    public function requestId(): ?string
    {
        return $this->stringOrNull('request_id');
    }

    public function from(): ?string
    {
        return $this->stringOrNull('from');
    }

    public function to(): ?string
    {
        return $this->stringOrNull('to');
    }

    public function perPage(): int
    {
        return $this->integer('per_page', self::DEFAULT_PER_PAGE);
    }

    /**
     * Noms des filtres réellement appliqués, triés : seuls les noms entrent
     * dans le journal d'audit, jamais les valeurs (une recherche peut contenir
     * un nom ou un email).
     *
     * @return list<string>
     */
    public function appliedFilterNames(): array
    {
        $names = array_values(array_filter(
            ['from', 'level', 'q', 'request_id', 'to', 'type'],
            fn (string $key): bool => $this->stringOrNull($key) !== null,
        ));

        sort($names);

        return $names;
    }

    private function stringOrNull(string $key): ?string
    {
        $value = $this->input($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
