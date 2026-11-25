<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Sonde du back-office admin (ticket #59).
 *
 * Première route réellement réservée au rôle `admin` : elle prouve que le
 * rôle est appliqué côté serveur. Les vérifications Redis, Pusher et FedaPay
 * seront ajoutées avec le tableau de bord admin complet.
 */
final class AdminHealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        DB::select('select 1');

        return response()->json([
            'api' => 'ok',
            'db' => 'ok',
        ]);
    }
}
