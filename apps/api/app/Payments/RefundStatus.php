<?php

declare(strict_types=1);

namespace App\Payments;

/**
 * Statuts d'une demande de remboursement (ticket #84, ADR-019).
 *
 * `processing` attend le prestataire, `manual` attend un virement humain,
 * `completed` et `failed` sont terminaux.
 */
enum RefundStatus: string
{
    case Processing = 'processing';
    case Manual = 'manual';
    case Completed = 'completed';
    case Failed = 'failed';

    public static function isOpenValue(string $value): bool
    {
        return in_array($value, [self::Processing->value, self::Manual->value], true);
    }

    /**
     * Statuts qui réservent encore une part du montant remboursable.
     *
     * @return list<string>
     */
    public static function reservedValues(): array
    {
        return [self::Processing->value, self::Manual->value, self::Completed->value];
    }
}
