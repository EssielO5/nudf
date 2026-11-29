<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Formatage monétaire commun aux emails (ticket #83).
 *
 * Les montants du domaine sont en centimes. Un total de 5 500 centimes vaut
 * 55 XOF : un email ne doit jamais afficher le brut en centimes. Le format
 * reste français (espace des milliers, virgule décimale), comme le web.
 */
final class Money
{
    public static function format(int $centimes, string $currency = 'XOF'): string
    {
        $decimals = $centimes % 100 === 0 ? 0 : 2;

        return number_format($centimes / 100, $decimals, ',', ' ').' '.$currency;
    }
}
