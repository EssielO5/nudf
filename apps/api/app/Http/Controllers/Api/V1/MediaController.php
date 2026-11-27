<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Middleware\ApiCacheControl;
use App\Support\Media\MediaUrl;
use App\Support\Media\PhotoKind;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lecture contrôlée d'une photo (ticket #63).
 *
 * Aucun fichier n'est exposé par le dossier public : la route vérifie la
 * signature permanente avant de streamer le disque privé. Une signature
 * absente, invalide, un nom qui ne correspond pas ou un média orphelin
 * répondent 404, jamais 403 : l'existence du média n'est pas révélée.
 *
 * La vérification du parent est volontairement limitée à son existence. Une
 * fiche en attente ou suspendue garde son aperçu pour son propriétaire ; son
 * URL signée n'est jamais listée par une route publique. Un média dont le
 * parent est supprimé répond 404.
 */
final class MediaController extends Controller
{
    use AbortsWithErrorCode;

    public function __invoke(
        Request $request,
        string $media,
        string $filename,
    ): StreamedResponse {
        $signature = $request->query('signature');

        if (! is_string($signature) || ! MediaUrl::verify($media, $filename, $signature)) {
            $this->abortWithErrorCode('RESOURCE_NOT_FOUND', 'Média introuvable.', 404);
        }

        $record = Media::query()
            ->where('uuid', $media)
            ->where('file_name', $filename)
            ->whereIn('collection_name', PhotoKind::publicCollections())
            ->first();

        // Le parent est relu par la relation morphTo : une fiche ou un plat
        // supprimé (même en soft delete) ne sert plus son ancienne photo.
        if ($record === null || $record->model === null) {
            $this->abortWithErrorCode('RESOURCE_NOT_FOUND', 'Média introuvable.', 404);
        }

        $kind = PhotoKind::fromCollection((string) $record->collection_name);

        // Le média doit être celui que la colonne publique référence. Une
        // ligne survivante après un remplacement ou une suppression ne sert
        // donc jamais son ancienne URL, même si le nettoyage disque a échoué.
        if (
            $kind === null
            || MediaUrl::relative($record) !== $record->model->getAttribute($kind->column())
        ) {
            $this->abortWithErrorCode('RESOURCE_NOT_FOUND', 'Média introuvable.', 404);
        }

        $disk = Storage::disk($record->disk);
        $path = $record->getPathRelativeToRoot();

        if (! $disk->exists($path)) {
            $this->abortWithErrorCode('RESOURCE_NOT_FOUND', 'Média introuvable.', 404);
        }

        // Le sanitizer et les collections imposent le WebP. Refuser tout autre
        // type ferme la porte à un SVG ou un GIF déposé par un futur import.
        $mime = (string) $record->mime_type;

        if ($mime !== 'image/webp') {
            $this->abortWithErrorCode('RESOURCE_NOT_FOUND', 'Média introuvable.', 404);
        }

        return $disk->response($path, $record->file_name, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$record->file_name.'"',
            'Cache-Control' => ApiCacheControl::PUBLIC_MEDIA_CACHE,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
