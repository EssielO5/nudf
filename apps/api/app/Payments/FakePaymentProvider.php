<?php

declare(strict_types=1);

namespace App\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Faux prestataire de paiement pour les tests et le local (ticket #82).
 *
 * Il imite le parcours FedaPay sans réseau : une intention est créée dans le
 * cache, l'URL de checkout est une adresse factice interceptable par
 * Playwright et les webhooks utilisent le même HMAC que la production. Le
 * montant et la devise viennent toujours de l'intention serveur.
 */
final class FakePaymentProvider implements PaymentProvider
{
    private const CACHE_PREFIX = 'fake-payment:';

    private const CACHE_TTL_HOURS = 24;

    public function name(): string
    {
        return 'fake';
    }

    public function initiate(PaymentIntent $intent): PaymentInitiation
    {
        $providerReference = 'FAKE-'.strtoupper(Str::random(12));
        $expiresAt = now()->addMinutes(max(1, (int) config('payments.checkout_ttl_minutes', 30)));

        Cache::put(self::cacheKey($providerReference), [
            'provider_reference' => $providerReference,
            'merchant_reference' => $intent->merchantReference,
            'amount' => $intent->amount,
            'currency' => $intent->currency,
            'status' => PaymentStatus::Pending->value,
            'return_url' => $intent->returnUrl,
            'expires_at' => $expiresAt->toDateTimeString(),
            'paid_at' => null,
            'method' => null,
        ], now()->addHours(self::CACHE_TTL_HOURS));

        return new PaymentInitiation(
            providerReference: $providerReference,
            checkoutUrl: 'https://fake-payments.test/checkout/'.$providerReference,
            expiresAt: $expiresAt->toDateTimeImmutable(),
            providerCurrencyId: $intent->currency,
        );
    }

    public function fetch(string $providerReference): ProviderPaymentStatus
    {
        $entry = Cache::get(self::cacheKey($providerReference));

        if (! is_array($entry)) {
            throw new PaymentRejected(
                'PAYMENT_STATUS_FETCH_FAILED',
                'Échec de récupération du statut. Réessayez.',
                502,
            );
        }

        return new ProviderPaymentStatus(
            providerReference: (string) $entry['provider_reference'],
            status: PaymentStatus::from((string) $entry['status']),
            amount: (int) $entry['amount'],
            currency: (string) $entry['currency'],
            merchantReference: (string) $entry['merchant_reference'],
            paidAt: is_string($entry['paid_at'] ?? null)
                ? new \DateTimeImmutable((string) $entry['paid_at'])
                : null,
            providerCurrencyId: (string) $entry['currency'],
            method: is_string($entry['method'] ?? null)
                ? PaymentMethod::tryFrom((string) $entry['method'])
                : null,
        );
    }

    public function refund(RefundIntent $intent): ProviderRefundResult
    {
        $providerReference = 'FAKE-RFD-'.strtoupper(Str::random(12));
        $processedAt = now()->toDateTimeImmutable();

        Cache::put(self::refundKey($providerReference), [
            'provider_reference' => $providerReference,
            'merchant_reference' => $intent->merchantReference,
            'order_reference' => $intent->orderReference,
            'amount' => $intent->amount,
            'currency' => $intent->currency,
            'method' => $intent->method->value,
            'status' => 'completed',
            'processed_at' => $processedAt->format(\DateTimeInterface::ATOM),
        ], now()->addHours(self::CACHE_TTL_HOURS));

        return new ProviderRefundResult($providerReference, true, $processedAt);
    }

    public function parseWebhook(string $payload, ?string $signature): ProviderEvent
    {
        $data = PaymentWebhookSignature::verify(
            $payload,
            $signature,
            (string) config('payments.fake.webhook_secret', 'fake-payment-webhook-secret'),
            (int) config('payments.webhook_tolerance_seconds', 300),
        );

        return ProviderEvent::fromPayload($data);
    }

    /**
     * Termine une intention factice, comme le ferait la page FedaPay.
     * Réservé aux tests et au parcours local.
     */
    public static function complete(string $providerReference, string $status, ?string $method = null): void
    {
        $key = self::cacheKey($providerReference);
        $entry = Cache::get($key);

        if (! is_array($entry)) {
            return;
        }

        $normalised = PaymentStatus::fromProvider($status);
        $entry['status'] = $normalised->value;
        $entry['paid_at'] = $normalised->isSuccessful()
            ? now()->toDateTimeString()
            : null;

        if ($method !== null) {
            $entry['method'] = PaymentMethod::tryFrom($method)?->value;
        }

        Cache::put($key, $entry, now()->addHours(self::CACHE_TTL_HOURS));
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function peek(string $providerReference): ?array
    {
        $entry = Cache::get(self::cacheKey($providerReference));

        return is_array($entry) ? $entry : null;
    }

    private static function cacheKey(string $providerReference): string
    {
        return self::CACHE_PREFIX.$providerReference;
    }

    private static function refundKey(string $providerReference): string
    {
        return 'fake-refund:'.$providerReference;
    }
}
