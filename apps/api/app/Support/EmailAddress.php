<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Validation minimale d'une adresse email de notification (ticket #83).
 *
 * Les comptes et restaurants stockent une adresse déjà validée, mais un
 * seeder, une fixture ou une donnée ancienne peut contenir une valeur
 * inutilisable. Aucune file d'emails ne doit recevoir une adresse invalide.
 */
final class EmailAddress
{
    public static function valid(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $email = trim($email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : $email;
    }
}
