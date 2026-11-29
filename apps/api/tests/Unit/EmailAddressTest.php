<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\EmailAddress;
use PHPUnit\Framework\TestCase;

/**
 * Validation des adresses de notification (ticket #83).
 *
 * Une adresse invalide ou porteuse d'un en-tête injecté ne doit jamais
 * entrer dans la file d'emails.
 */
final class EmailAddressTest extends TestCase
{
    public function test_it_accepts_and_trims_a_valid_address(): void
    {
        $this->assertSame(
            'client@example.test',
            EmailAddress::valid(' client@example.test '),
        );
    }

    public function test_it_rejects_a_missing_or_invalid_address(): void
    {
        $this->assertNull(EmailAddress::valid(null));
        $this->assertNull(EmailAddress::valid(''));
        $this->assertNull(EmailAddress::valid('pas-un-email'));
    }

    public function test_it_rejects_header_injection(): void
    {
        $this->assertNull(EmailAddress::valid(
            "client@example.test\r\nBcc: intrus@example.test",
        ));
    }
}
