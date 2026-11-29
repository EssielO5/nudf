<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Refuse une suite de 13 à 19 chiffres, avec espaces ou tirets optionnels.
 *
 * Ce garde-fou empêche qu'un numéro de carte saisi par erreur dans un motif,
 * une note ou une référence de virement atteigne la base ou le journal. Les
 * numéros de téléphone (10 chiffres) et les références courtes restent
 * acceptés.
 */
final class NoCardNumber implements ValidationRule
{
    private const PATTERN = '/\b(?:\d[ -]?){13,19}\b/';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        if (preg_match(self::PATTERN, $value) === 1) {
            $fail('Le champ :attribute ne doit pas contenir un numéro de carte.');
        }
    }
}
