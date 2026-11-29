<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

/**
 * Formatage monétaire des emails (ticket #83).
 *
 * Le domaine garde des centimes XOF : un total de 5 500 centimes vaut 55 XOF.
 * Les emails ne doivent jamais afficher le montant brut en centimes.
 */
final class MoneyFormatTest extends TestCase
{
    public function test_it_converts_centimes_to_whole_currency_units(): void
    {
        $this->assertSame('55 XOF', Money::format(5500));
        $this->assertSame('0 XOF', Money::format(0));
    }

    public function test_it_keeps_subunits_when_the_amount_is_not_whole(): void
    {
        $this->assertSame('55,50 XOF', Money::format(5550));
    }
}
