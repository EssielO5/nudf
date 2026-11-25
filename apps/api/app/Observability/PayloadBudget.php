<?php

declare(strict_types=1);

namespace App\Observability;

/**
 * Budget de parcours d'un contexte de journal d'erreurs (ticket #56).
 *
 * Les limites par niveau de `ErrorSanitizer` ne bornent pas le total : un
 * tableau imbriqué peut multiplier les nœuds. Ce compteur partagé arrête la
 * sanitisation à un plafond global, pour que la réponse ne paie jamais un
 * parcours non borné.
 */
final class PayloadBudget
{
    private int $remaining;

    public function __construct(int $maxNodes)
    {
        $this->remaining = max(0, $maxNodes);
    }

    public function consume(): bool
    {
        if ($this->remaining <= 0) {
            return false;
        }

        $this->remaining--;

        return true;
    }

    public function exhausted(): bool
    {
        return $this->remaining <= 0;
    }
}
