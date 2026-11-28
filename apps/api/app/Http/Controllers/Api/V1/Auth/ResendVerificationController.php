<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Renvoi de l'email de vérification (ticket #59, garde ajoutée #74).
 *
 * Route authentifiée et limitée à 10 requêtes par minute. Un compte déjà
 * vérifié ou sans email (client inscrit par téléphone) reçoit la même réponse
 * sans nouvel email : la route reste idempotente et ne fabrique aucune adresse.
 */
final class ResendVerificationController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user instanceof User
            && $user->email !== null
            && ! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json(['ok' => true]);
    }
}
