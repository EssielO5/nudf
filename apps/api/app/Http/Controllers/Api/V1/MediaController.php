<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\AbortsWithErrorCode;
use App\Http\Controllers\Controller;
use App\Support\Media\MediaUrl;
use App\Support\Media\PhotoKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lecture contrôlée d'une photo (ticket #63).
 *
 * Aucun fichier n'est exposé par le dossier public : la route vérifie la
 * signature permanente avant de streamer le disque privé. Une signature
 * absente, invalide ou un nom de fichier qui ne correspond pas répond 404,
 * jamais 403 : l'existence du média n'est pas révélée.
 */
final class MediaController extends Controller
{
    use AbortsWithErrorCode;

    public function __invoke(Request $request, string $media, string $filename): StreamedResponse|JsonResponse
    {
        $signature = $request->query('signature');

        if (! is_string($signature) || ! MediaUrl::verify($media, $filename, $signature)) {
            return $this->notFound();
        }

        $record = Media::query()
            ->where('uuid', $media)
            ->where('file_name', $filename)
            ->whereIn('collection_name', PhotoKind::publicCollections())
            ->first();

        if ($record === null) {
            return $this->notFound();
        }

        $disk = Storage::disk($record->disk);
        $path = $record->getPathRelativeToRoot();

        if (! $disk->exists($path)) {
            return $this->notFound();
        }

        $mime = (string) $record->mime_type;

        if (! str_starts_with($mime, 'image/')) {
            $mime = 'application/octet-stream';
        }

        return $disk->response($path, $record->file_name, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.$record->file_name.'"',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function notFound(): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => 'RESOURCE_NOT_FOUND',
                'message' => 'Média introuvable.',
                'details' => [],
            ],
        ], 404);
    }
}
