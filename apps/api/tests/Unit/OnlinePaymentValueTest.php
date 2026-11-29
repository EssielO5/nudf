<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Payments\FedapayPaymentProvider;
use App\Payments\PaymentRejected;
use App\Payments\ProviderEvent;
use PHPUnit\Framework\TestCase;

/**
 * Montants à la frontière FedaPay (ticket #82, ADR-032).
 *
 * Le domaine garde des centimes XOF. FedaPay attend des unités entières :
 * 5 500 centimes = 55 XOF. Un total non divisible par 100 est refusé, jamais
 * tronqué ni arrondi. Les webhooks font le chemin inverse avant comparaison.
 */
class OnlinePaymentValueTest extends TestCase
{
    public function test_fedapay_receives_whole_xof_units(): void
    {
        $this->assertSame(55, FedapayPaymentProvider::toProviderAmount(5500));
        $this->assertSame(2500, FedapayPaymentProvider::toProviderAmount(250000));
    }

    public function test_fedapay_refuses_a_fractional_xof_amount(): void
    {
        $this->expectException(PaymentRejected::class);

        FedapayPaymentProvider::toProviderAmount(5501);
    }

    public function test_webhook_amount_is_converted_back_to_cents(): void
    {
        $event = ProviderEvent::fromPayload([
            'id' => 'evt_unit',
            'name' => 'transaction.approved',
            'object' => [
                'id' => 42,
                'merchant_reference' => 'PAY-20261129-ABCDEFGHIJ',
                'amount' => 55,
                'currency' => ['iso' => 'XOF'],
                'status' => 'approved',
            ],
        ]);

        $this->assertSame(5500, $event->amount);
    }
}
