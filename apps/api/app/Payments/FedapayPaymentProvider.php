<?php

declare(strict_types=1);

namespace App\Payments;

use FedaPay\FedaPay;
use FedaPay\Payout;
use FedaPay\Transaction;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Adaptateur FedaPay (ticket #82, ADR-032).
 *
 * Les clés viennent uniquement de la configuration d'environnement. La
 * création de transaction puis de token suit le parcours de redirection
 * documenté par FedaPay. Aucun objet de la librairie ne sort de l'adaptateur :
 * le service ne voit que des DTO normalisés.
 */
final class FedapayPaymentProvider implements PaymentProvider
{
    public function name(): string
    {
        return 'fedapay';
    }

    public function initiate(PaymentIntent $intent): PaymentInitiation
    {
        $this->configure();

        $providerAmount = self::toProviderAmount($intent->amount);

        try {
            $transaction = Transaction::create([
                'description' => 'Commande '.$intent->orderReference,
                'amount' => $providerAmount,
                'currency' => ['iso' => $intent->currency],
                'callback_url' => $intent->returnUrl,
                'merchant_reference' => $intent->merchantReference,
                'custom_metadata' => [
                    'order_reference' => $intent->orderReference,
                    'payment_reference' => $intent->merchantReference,
                    'currency' => $intent->currency,
                ],
                'customer' => $this->customer($intent),
            ]);

            $token = $transaction->generateToken();
        } catch (Throwable $exception) {
            // L'exception du SDK peut recopier la requête (nom, téléphone) :
            // seule sa classe entre dans le journal.
            Log::warning('payments.provider_init_failed', [
                'provider' => $this->name(),
                'exception' => $exception::class,
            ]);

            throw new PaymentRejected(
                'PAYMENT_INIT_FAILED',
                'Échec de l\'initialisation du paiement. Réessayez.',
                502,
            );
        }

        $checkoutUrl = (string) ($token->url ?? '');

        if ($checkoutUrl === '') {
            throw new PaymentRejected(
                'PAYMENT_INIT_FAILED',
                'Échec de l\'initialisation du paiement. Réessayez.',
                502,
            );
        }

        $expiresAt = now()
            ->addMinutes(max(1, (int) config('payments.checkout_ttl_minutes', 30)))
            ->toDateTimeImmutable();

        $currencyId = $transaction->currency_id ?? null;

        return new PaymentInitiation(
            providerReference: (string) $transaction->id,
            checkoutUrl: $checkoutUrl,
            expiresAt: $expiresAt,
            providerCurrencyId: is_scalar($currencyId) ? (string) $currencyId : null,
        );
    }

    public function fetch(string $providerReference): ProviderPaymentStatus
    {
        $this->configure();

        try {
            $transaction = Transaction::retrieve($providerReference);
        } catch (Throwable $exception) {
            Log::warning('payments.provider_status_failed', [
                'provider' => $this->name(),
                'exception' => $exception::class,
            ]);

            throw new PaymentRejected(
                'PAYMENT_STATUS_FETCH_FAILED',
                'Échec de récupération du statut. Réessayez.',
                502,
            );
        }

        return new ProviderPaymentStatus(
            providerReference: (string) ($transaction->id ?? $providerReference),
            status: PaymentStatus::fromProvider(
                isset($transaction->status) ? (string) $transaction->status : null,
            ),
            amount: isset($transaction->amount) ? (int) $transaction->amount * 100 : null,
            currency: $this->currencyIso($transaction->currency ?? null),
            merchantReference: isset($transaction->merchant_reference)
                ? (string) $transaction->merchant_reference
                : null,
            paidAt: $this->date($transaction->approved_at ?? null),
            providerCurrencyId: isset($transaction->currency_id)
                ? (string) $transaction->currency_id
                : null,
            method: PaymentMethod::fromProviderMode(
                isset($transaction->mode) ? (string) $transaction->mode : null,
            ),
        );
    }

    /**
     * Remboursement MTN automatique (ticket #84, ADR-019).
     *
     * FedaPay ne permet pas de rembourser une transaction par API. Le parcours
     * automatique documenté pour MTN est un payout Mobile Money vers le
     * client. Le service n'appelle cette méthode que pour MTN ; un refus lève
     * `PaymentRejected` sans exposer le corps de la réponse du prestataire.
     */
    public function refund(RefundIntent $intent): ProviderRefundResult
    {
        if (! $intent->method->supportsAutomaticRefund()) {
            throw new PaymentRejected(
                'REFUND_PROVIDER_FAILED',
                'Ce moyen de paiement ne permet pas un remboursement automatique.',
                502,
            );
        }

        $this->configure();

        $phone = trim((string) $intent->customerPhone);

        if ($phone === '') {
            throw new PaymentRejected(
                'REFUND_PROVIDER_FAILED',
                'Le remboursement automatique exige un numéro Mobile Money.',
                502,
            );
        }

        try {
            $payout = Payout::create([
                'description' => 'Remboursement '.$intent->merchantReference,
                'amount' => self::toProviderAmount($intent->amount),
                'currency' => ['iso' => $intent->currency],
                'mode' => (string) config('payments.fedapay_refund_payout_mode', 'mtn_open'),
                'merchant_reference' => $intent->merchantReference,
                'custom_metadata' => [
                    'order_reference' => $intent->orderReference,
                    'refund_reference' => $intent->merchantReference,
                ],
                'customer' => $this->refundCustomer($intent, $phone),
            ]);

            $payout->sendNow();
        } catch (PaymentRejected $rejection) {
            throw $rejection;
        } catch (Throwable $exception) {
            Log::warning('payments.provider_refund_failed', [
                'provider' => $this->name(),
                'exception' => $exception::class,
            ]);

            throw new PaymentRejected(
                'REFUND_PROVIDER_FAILED',
                'Le remboursement n\'a pas abouti chez le prestataire.',
                502,
            );
        }

        $status = strtolower(trim((string) ($payout->status ?? '')));
        $completed = in_array($status, ['sent', 'approved', 'transferred'], true);

        return new ProviderRefundResult(
            providerReference: (string) ($payout->id ?? ''),
            completed: $completed,
            processedAt: $completed ? now()->toDateTimeImmutable() : null,
        );
    }

    public function parseWebhook(string $payload, ?string $signature): ProviderEvent
    {
        $secret = (string) config('payments.fedapay.webhook_secret', '');

        $data = PaymentWebhookSignature::verify(
            $payload,
            $signature,
            $secret,
            (int) config('payments.webhook_tolerance_seconds', 300),
        );

        return ProviderEvent::fromPayload($data);
    }

    /**
     * FedaPay attend des unités XOF entières, pas des centimes.
     */
    public static function toProviderAmount(int $amountCents): int
    {
        if ($amountCents <= 0 || $amountCents % 100 !== 0) {
            throw new PaymentRejected(
                'PAYMENT_INVALID_AMOUNT',
                'Montant invalide.',
                422,
            );
        }

        return intdiv($amountCents, 100);
    }

    private function configure(): void
    {
        FedaPay::setApiKey((string) config('payments.fedapay.secret_key', ''));
        FedaPay::setEnvironment((string) config('payments.fedapay.environment', 'sandbox'));
    }

    /**
     * @return array<string, mixed>
     */
    private function customer(PaymentIntent $intent): array
    {
        $name = trim((string) $intent->customerName);
        $parts = $name === '' ? [] : (preg_split('/\s+/', $name) ?: []);
        $firstname = $parts[0] ?? 'Client';
        $lastname = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : $firstname;

        $customer = [
            'firstname' => mb_substr($firstname, 0, 80),
            'lastname' => mb_substr($lastname, 0, 80),
        ];

        if ($intent->customerPhone !== null && $intent->customerPhone !== '') {
            $customer['phone_number'] = [
                'number' => $intent->customerPhone,
                'country' => (string) config('payments.fedapay.country', 'bj'),
            ];
        }

        return $customer;
    }

    /**
     * Client du payout : nom et numéro Mobile Money uniquement. Le prestataire
     * en a besoin pour créditer le wallet ; aucune donnée carte n'est lue ni
     * transmise.
     *
     * @return array<string, mixed>
     */
    private function refundCustomer(RefundIntent $intent, string $phone): array
    {
        $name = trim((string) $intent->customerName);
        $parts = $name === '' ? [] : (preg_split('/\s+/', $name) ?: []);
        $firstname = $parts[0] ?? 'Client';
        $lastname = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : $firstname;

        return [
            'firstname' => mb_substr($firstname, 0, 80),
            'lastname' => mb_substr($lastname, 0, 80),
            'phone_number' => [
                'number' => $phone,
                'country' => (string) config('payments.fedapay.country', 'bj'),
            ],
        ];
    }

    private function currencyIso(mixed $currency): ?string
    {
        if (is_string($currency) && $currency !== '') {
            return strtoupper(substr($currency, 0, 3));
        }

        if (is_object($currency) && isset($currency->iso)) {
            return strtoupper(substr((string) $currency->iso, 0, 3));
        }

        if (is_array($currency) && isset($currency['iso'])) {
            return strtoupper(substr((string) $currency['iso'], 0, 3));
        }

        return null;
    }

    private function date(mixed $value): ?\DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (Throwable) {
            return null;
        }
    }
}
