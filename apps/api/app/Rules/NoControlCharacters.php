<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuse les caractères de contrôle dans un texte libre (revue sécurité #73).
 *
 * PostgreSQL rejette l'octet nul et une chaîne mal encodée, ce qui
 * transformerait une validation en erreur 500. Les tabulations, retours à la
 * ligne et retours chariot restent autorisés pour les zones de texte.
 */
final class NoControlCharacters implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        if (! mb_check_encoding($value, 'UTF-8')) {
            $fail('Le texte contient un encodage invalide.');

            return;
        }

        $withoutAllowedWhitespace = str_replace(["\t", "\n", "\r"], '', $value);

        if (preg_match('/\p{Cc}/u', $withoutAllowedWhitespace) === 1) {
            $fail('Le texte contient des caractères de contrôle interdits.');
        }
    }
}
