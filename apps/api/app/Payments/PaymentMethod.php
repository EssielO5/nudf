<?php

declare(strict_types=1);

namespace App\Payments;

/**
 * Moyen de paiement réellement utilisé chez le prestataire (ticket #84).
 *
 * La commande ne distingue que `cash` et `mobile_money` ; l'opérateur ou la
 * carte n'est connu qu'après le paiement. Ce moyen pilote le remboursement :
 * MTN est automatique via FedaPay, les autres restent manuels (ADR-019).
 * Aucune donnée carte n'est stockée : la valeur `card` dit seulement qu'une
 * carte a servi.
 */
enum PaymentMethod: string
{
    case MtnMobileMoney = 'mtn_mobile_money';
    case MoovMoney = 'moov_money';
    case CeltiisCash = 'celtiis_cash';
    case Card = 'card';
    case Other = 'other';
    // Paiement simulé du mode démo (ADR-035) : aucun fonds réel.
    case Demo = 'demo';

    /**
     * Normalise le mode FedaPay (`mtn_open`, `moov`, `sbin`, `visa`…).
     */
    public static function fromProviderMode(?string $mode): ?self
    {
        $mode = strtolower(trim((string) $mode));

        if ($mode === '') {
            return null;
        }

        return match (true) {
            $mode === 'mtn', $mode === 'mtn_open',
            str_starts_with($mode, 'mtn_') => self::MtnMobileMoney,
            $mode === 'moov', $mode === 'moov_money',
            str_starts_with($mode, 'moov_') => self::MoovMoney,
            $mode === 'sbin', $mode === 'celtiis', $mode === 'celtiis_cash',
            $mode === 'celtis' => self::CeltiisCash,
            $mode === 'card', $mode === 'bank_card', $mode === 'visa',
            $mode === 'mastercard' => self::Card,
            default => self::Other,
        };
    }

    /**
     * Seul MTN est remboursable automatiquement chez FedaPay (ADR-019).
     */
    public function supportsAutomaticRefund(): bool
    {
        return $this === self::MtnMobileMoney;
    }

    /**
     * Taux de frais FedaPay en pourcentage, lu uniquement dans la
     * configuration (`payments.fees`). Jamais une valeur en dur ici.
     */
    public function feePercent(): float
    {
        $value = config(
            'payments.fees.'.$this->value,
            config('payments.fees.other', 0.0),
        );

        return is_numeric($value) ? max(0.0, (float) $value) : 0.0;
    }
}
