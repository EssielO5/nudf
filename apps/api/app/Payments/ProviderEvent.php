<?php

declare(strict_types=1);

namespace App\Payments;

use Illuminate\Support\Arr;

/**
 * Événement de webhook normalisé et expurgé (ticket #82, ADR-032).
 *
 * Le payload conservé est construit par liste blanche : identifiants,
 * montant, devise, statut et références uniquement. Les données client et
 * carte ne franchissent jamais cette frontière.
 */
final class ProviderEvent
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $eventId,
        public readonly string $type,
        public readonly PaymentStatus $status,
        public readonly ?string $providerReference,
        public readonly ?string $merchantReference,
        public readonly ?int $amount,
        public readonly ?string $currency,
        public readonly array $payload,
        public readonly ?string $providerCurrencyId = null,
        public readonly ?PaymentMethod $method = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromPayload(array $data): self
    {
        $rawType = $data['name'] ?? $data['type'] ?? '';
        $type = is_scalar($rawType) ? (string) $rawType : '';
        $object = self::transactionObject($data);
        $metadata = is_array($object['custom_metadata'] ?? null)
            ? $object['custom_metadata']
            : [];

        $eventId = $data['id'] ?? null;

        if (! is_scalar($eventId) || (string) $eventId === '') {
            $eventId = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        }

        $eventId = (string) $eventId;
        $providerReference = $object['id'] ?? $data['object_id'] ?? null;
        $merchantReference = $object['merchant_reference']
            ?? $metadata['payment_reference']
            ?? null;

        $currency = null;

        if (is_array($object['currency'] ?? null)) {
            $currency = $object['currency']['iso'] ?? null;
        } elseif (is_string($object['currency'] ?? null)) {
            $currency = $object['currency'];
        }

        $currency = $currency
            ?? $object['currency_iso']
            ?? $metadata['currency']
            ?? null;

        $providerCurrencyId = $object['currency_id']
            ?? $metadata['currency_id']
            ?? null;

        $method = PaymentMethod::fromProviderMode(
            is_string($object['mode'] ?? null)
                ? (string) $object['mode']
                : (is_string($object['payment_mode'] ?? null)
                    ? (string) $object['payment_mode']
                    : (is_string($object['payment_method'] ?? null)
                        ? (string) $object['payment_method']
                        : null)),
        );

        $status = PaymentStatus::fromProvider(
            is_string($object['status'] ?? null) ? (string) $object['status'] : null,
        );

        if ($status === PaymentStatus::Pending) {
            $status = PaymentStatus::fromEventType($type);
        }

        $currency = is_string($currency)
            ? strtoupper(substr($currency, 0, 3))
            : null;

        // FedaPay exprime le montant en unités XOF, sans sous-unité, alors
        // que le domaine garde des centimes. Le facteur est appliqué ici, à la
        // frontière du prestataire, pour que le service compare toujours des
        // centimes au montant de la commande.
        $amount = is_numeric($object['amount'] ?? null)
            ? (int) $object['amount']
            : null;

        if ($amount !== null && ($currency === null || $currency === 'XOF')) {
            $amount *= 100;
        }

        return new self(
            eventId: substr($eventId, 0, 120),
            type: substr($type === '' ? 'unknown' : $type, 0, 80),
            status: $status,
            providerReference: is_scalar($providerReference)
                ? substr((string) $providerReference, 0, 120)
                : null,
            merchantReference: is_string($merchantReference)
                ? substr($merchantReference, 0, 80)
                : null,
            amount: $amount,
            currency: $currency,
            payload: self::sanitize($data),
            providerCurrencyId: is_scalar($providerCurrencyId)
                ? substr((string) $providerCurrencyId, 0, 40)
                : null,
            method: $method,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function sanitize(array $data): array
    {
        $event = Arr::only($data, [
            'id',
            'name',
            'type',
            'object_id',
            'created_at',
        ]);

        // Un champ de preuve inattendu (tableau, objet) ne doit pas recopier
        // une structure arbitraire dans le journal.
        foreach (array_keys($event) as $key) {
            if (! is_scalar($event[$key]) && $event[$key] !== null) {
                unset($event[$key]);
            }
        }

        $object = self::transactionObject($data);
        $safeObject = self::scalarOnly(Arr::only($object, [
            'id',
            'reference',
            'merchant_reference',
            'amount',
            'status',
            'currency_id',
            'mode',
            'payment_mode',
            'payment_method',
            'created_at',
            'approved_at',
            'canceled_at',
            'cancelled_at',
            'declined_at',
            'refunded_at',
            'transferred_at',
        ]));

        if (is_array($object['currency'] ?? null)) {
            $safeObject['currency'] = self::scalarOnly(
                Arr::only($object['currency'], ['iso']),
            );
        }

        if (is_array($object['custom_metadata'] ?? null)) {
            $safeObject['custom_metadata'] = self::scalarOnly(
                Arr::only(
                    $object['custom_metadata'],
                    ['order_reference', 'payment_reference', 'currency'],
                ),
            );
        }

        $event['object'] = $safeObject;

        return $event;
    }

    /**
     * FedaPay expose selon les versions la transaction dans `object`,
     * `entity` ou `data`. `object` peut aussi être le simple nom du type
     * d'événement : on préfère le premier tableau qui ressemble à une
     * transaction (montant, référence marchande ou statut).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function transactionObject(array $data): array
    {
        $fallback = [];

        foreach (['object', 'entity', 'data'] as $key) {
            $candidate = $data[$key] ?? null;

            if (! is_array($candidate)) {
                continue;
            }

            if ($fallback === []) {
                $fallback = $candidate;
            }

            if (array_key_exists('amount', $candidate)
                || array_key_exists('merchant_reference', $candidate)
                || array_key_exists('status', $candidate)) {
                return $candidate;
            }
        }

        return $fallback;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function scalarOnly(array $values): array
    {
        return array_filter(
            $values,
            static fn (mixed $value): bool => $value === null || is_scalar($value),
        );
    }
}
