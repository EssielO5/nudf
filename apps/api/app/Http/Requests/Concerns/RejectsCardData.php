<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

/**
 * Champs carte explicitement interdits sur une route qui n'en a pas besoin
 * (ticket #84, ADR-019). Point unique pour que les trois requêtes de
 * remboursement et de reversement ne divergent pas.
 */
trait RejectsCardData
{
    /**
     * @return array<string, list<string>>
     */
    protected function cardFieldRules(): array
    {
        return [
            'card_number' => ['prohibited'],
            'card' => ['prohibited'],
            'cvv' => ['prohibited'],
            'expiry' => ['prohibited'],
        ];
    }
}
