<?php

declare(strict_types=1);

namespace App\Payments;

/**
 * Statuts normalisés d'une tentative de paiement (ticket #82, ADR-032).
 *
 * Ils sont distincts de l'ENUM historique `orders.payment_status`, dont les
 * valeurs restent `pending`, `captured`, `failed` et `refunded`.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Refunded = 'refunded';

    /**
     * Normalise un statut de prestataire, y compris les variantes FedaPay
     * (`transferred`, `canceled`, `partially_refunded`).
     */
    public static function fromProvider(?string $value): self
    {
        $value = strtolower(trim((string) $value));

        return match ($value) {
            'approved', 'transferred', 'captured', 'paid' => self::Approved,
            'declined', 'failed', 'rejected' => self::Declined,
            'canceled', 'cancelled' => self::Cancelled,
            'expired' => self::Expired,
            'refunded', 'partially_refunded', 'approved_partially_refunded',
            'transferred_partially_refunded' => self::Refunded,
            default => self::Pending,
        };
    }

    public static function fromEventType(string $type): self
    {
        return match (strtolower(trim($type))) {
            'transaction.approved', 'transaction.transferred' => self::Approved,
            'transaction.declined' => self::Declined,
            'transaction.canceled', 'transaction.cancelled' => self::Cancelled,
            'transaction.refunded' => self::Refunded,
            default => self::Pending,
        };
    }

    public function isSuccessful(): bool
    {
        return $this === self::Approved;
    }

    public function isTerminal(): bool
    {
        return $this !== self::Pending;
    }

    /**
     * Valeur recopiée dans l'ENUM historique `orders.payment_status`.
     */
    public function orderPaymentStatus(): string
    {
        return match ($this) {
            self::Approved => 'captured',
            self::Declined, self::Cancelled, self::Expired => 'failed',
            self::Refunded => 'refunded',
            self::Pending => 'pending',
        };
    }
}
