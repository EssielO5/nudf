<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Payments\PaymentMode;
use Illuminate\Http\JsonResponse;

/**
 * Configuration publique minimale (mode démo, ADR-035).
 *
 * Elle ne renvoie qu'un booléen : le web affiche le bandeau « paiement
 * simulé » sans jamais lire le nom du prestataire ni un secret.
 */
final class PublicConfigController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'payment' => ['demo_mode' => PaymentMode::isDemo()],
        ]);
    }
}
