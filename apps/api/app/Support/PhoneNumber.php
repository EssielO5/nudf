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

    /**
     * Masque un téléphone normalisé pour une réponse d'API (ADR-028).
     *
     * Le client a besoin de reconnaître son numéro, pas de le relire en
     * entier : une commande invitée se suit avec la référence et le
     * téléphone, jamais avec une PII exposée par la réponse.
     */
    public static function mask(string $value): string
    {
        $normalized = self::normalize($value);

        if (! str_starts_with($normalized, '+')) {
            return '***';
        }

        $digits = substr($normalized, 1);

        if (strlen($digits) < 6) {
            return '***';
        }

        return '+'.substr($digits, 0, 3)
            .str_repeat('*', max(0, strlen($digits) - 5))
            .substr($digits, -2);
    }
}
