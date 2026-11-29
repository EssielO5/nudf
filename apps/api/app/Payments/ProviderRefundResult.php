<?php

declare(strict_types=1);

namespace App\Payments;

use DateTimeImmutable;

/**
 * Résultat d'un remboursement tenté chez le prestataire (ticket #84).
 *
 * `completed` signifie que le prestataire a déjà traité le remboursement ;
 * `false` laisse la demande en traitement, à confirmer par l'admin. Aucun
 * statut brut du prestataire ne sort de l'adaptateur.
 */
final class ProviderRefundResult
{
    public function __construct(
        public readonly string $providerReference,
        public readonly bool $completed,
        public readonly ?DateTimeImmutable $processedAt = null,
    ) {}
}
