<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Normalisation des numéros de téléphone (ticket #59).
 *
 * Un même numéro doit être stocké et recherché sous la même forme, que
 * l'utilisateur l'ait saisi avec des espaces, des points, un préfixe `00` ou
 * un `+`. Aucun pays n'est deviné : un numéro national sans indicatif reste
 * refusé par la validation.
 */
final class PhoneNumber
{
    public static function normalize(string $value): string
    {
        $normalized = (string) preg_replace('/[\s().-]+/', '', trim($value));

        if (str_starts_with($normalized, '00')) {
            $normalized = '+'.substr($normalized, 2);
        }

        return $normalized;
    }
}
