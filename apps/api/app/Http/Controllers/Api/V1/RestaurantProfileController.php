<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\HandlesPhotoUploads;
use App\Http\Controllers\Concerns\ResolvesOwnedRestaurant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PhotoUploadRequest;
use App\Http\Requests\Api\V1\UpdateRestaurantProfileRequest;
use App\Http\Resources\RestaurantProfileResource;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\Media\PhotoKind;
use App\Support\Media\PhotoManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

/**
 * Fiche et horaires du restaurateur connecté (ticket #61).
 *
 * Aucune route ne prend d'identifiant de restaurant : la cible est toujours la
 * fiche du compte, donc aucun IDOR possible. La Policy reste une seconde
 * barrière d'autorisation, comme pour les statistiques et l'onboarding.
 *
 * Le slug n'est jamais régénéré : un changement de nom ne casse pas les liens
 * publics déjà partagés. Le pays et les drapeaux serveur restent hors du
 * formulaire.
 *
 * Suivi #68 : les changements de nom et de description d'une fiche approuvée
 * sont publiés immédiatement ; la re-modération reste à décider.
 */
final class RestaurantProfileController extends Controller
{
    use HandlesPhotoUploads;
    use ResolvesOwnedRestaurant;

    public function __construct(private readonly PhotoManager $photos) {}

    /**
     * @var list<string>
     */
    private const EDITABLE_FIELDS = [
        'name',
        'description',
        'phone',
        'email',
        'address',
        'city',
        'cuisine_type',
        'price_range',
        'opening_hours',
    ];

    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'viewProfile', Restaurant::class);

        return response()->json([
            'restaurant' => new RestaurantProfileResource($restaurant),
        ]);
    }

    public function update(UpdateRestaurantProfileRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'updateProfile', Restaurant::class);

        $data = Arr::only($request->validated(), self::EDITABLE_FIELDS);

        // Une seule sauvegarde : l'observateur d'audit écrit un événement
        // unique avec l'avant et l'après de tous les champs modifiés.
        $restaurant->fill($data)->save();

        return response()->json([
            'restaurant' => new RestaurantProfileResource($restaurant->fresh()),
        ]);
    }

    public function uploadCover(PhotoUploadRequest $request): JsonResponse
    {
        return $this->replacePhoto($request, PhotoKind::RestaurantCover);
    }

    public function deleteCover(Request $request): JsonResponse
    {
        return $this->removePhoto($request, PhotoKind::RestaurantCover);
    }

    public function uploadLogo(PhotoUploadRequest $request): JsonResponse
    {
        return $this->replacePhoto($request, PhotoKind::RestaurantLogo);
    }

    public function deleteLogo(Request $request): JsonResponse
    {
        return $this->removePhoto($request, PhotoKind::RestaurantLogo);
    }

    private function replacePhoto(PhotoUploadRequest $request, PhotoKind $kind): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'updateProfile', Restaurant::class);
        $file = $request->file('photo');

        if (! $file instanceof UploadedFile) {
            $this->abortWithErrorCode(
                'VALIDATION_FAILED',
                'Choisissez une photo.',
                422,
                ['photo' => ['Choisissez une photo.']],
            );
        }

        $this->withPhotoErrors(
            fn () => $this->photos->replace($restaurant, $file, $kind),
        );

        return response()->json([
            'restaurant' => new RestaurantProfileResource($restaurant->fresh()),
        ]);
    }

    private function removePhoto(Request $request, PhotoKind $kind): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $restaurant = $this->resolveOwnedRestaurantFor($user, 'updateProfile', Restaurant::class);

        $this->photos->remove($restaurant, $kind);

        return response()->json([
            'restaurant' => new RestaurantProfileResource($restaurant->fresh()),
        ]);
    }
}
