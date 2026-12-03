<?php

declare(strict_types=1);

namespace App\Payments;

/**
 * Marque un prestataire qui valide le paiement dès l'initiation, sans page de
 * checkout externe (mode démo, ADR-035). Le service relit alors le statut tout
 * de suite et applique l'approbation par le chemin normal.
 */
interface ImmediatelyApprovingProvider extends PaymentProvider {}
