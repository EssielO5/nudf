<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Audit\AuditRecorder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * Remplacement et suppression d'une photo unique (ticket #63).
 *
 * La médiathèque porte le fichier et ses métadonnées ; la colonne de contrat
 * (`cover_image`, `logo`, `image`) garde l'URL relative signée, ce qui évite
 * une requête média par restaurant ou par plat au rendu public.
 *
 * Le remplacement est préparé dans une collection `*_staging` : le nouveau
 * fichier y est ajouté, déplacé en collection publique, puis seulement la
 * colonne est sauvegardée. Si cette sauvegarde échoue, le nouveau média est
 * supprimé et l'ancien fichier, sa ligne et l'ancienne URL restent intacts.
 *
 * Toute écriture est auditée avec l'avant et l'après. Une suppression est
 * idempotente : sans média, la colonne est nettoyée sans inventer d'événement.
 */
final class PhotoManager
{
    public function __construct(
        private readonly ImageSanitizer $sanitizer,
        private readonly AuditRecorder $audit,
    ) {}

    public function replace(Model $model, UploadedFile $file, PhotoKind $kind): Media
    {
        if (! $model instanceof HasMedia) {
            throw new \InvalidArgumentException('Le modèle doit gérer des médias.');
        }

        $previous = $model->getFirstMedia($kind->collection());
        $previousPayload = $previous === null ? null : $this->payload($previous);
        $processed = $this->sanitizer->sanitize($file, $kind);
        $staging = null;

        try {
            $staging = $model->addMedia($processed->path)
                ->usingName($processed->name)
                ->usingFileName($processed->fileName)
                ->withCustomProperties([
                    'width' => $processed->width,
                    'height' => $processed->height,
                ])
                ->toMediaCollection($kind->stagingCollection());

            $staging->collection_name = $kind->collection();
            $staging->save();
        } catch (Throwable $exception) {
            $staging?->delete();
            report($exception);

            throw ImageRejected::storageFailed();
        } finally {
            @unlink($processed->path);
        }

        if (! $staging instanceof Media) {
            throw ImageRejected::storageFailed();
        }

        try {
            $model->forceFill([$kind->column() => MediaUrl::relative($staging)])->save();
        } catch (Throwable $exception) {
            // La colonne publique n'a pas bougé : le nouveau média est retiré
            // et l'ancien fichier reste servi par son ancienne URL.
            $staging->delete();
            report($exception);

            throw ImageRejected::storageFailed();
        }

        if ($previous !== null && $previous->getKey() !== $staging->getKey()) {
            try {
                $previous->delete();
            } catch (Throwable $exception) {
                // La colonne pointe déjà sur le nouveau média : l'ancienne
                // URL sera refusée par le contrôle de colonne même si le
                // nettoyage du fichier a échoué. On ne fait pas échouer une
                // mise à jour réussie pour un ménage raté.
                report($exception);
            }
        }

        $this->audit->record(
            $kind->uploadedEvent(),
            $model,
            $previousPayload,
            $this->payload($staging),
        );

        return $staging;
    }

    public function remove(Model $model, PhotoKind $kind): void
    {
        if (! $model instanceof HasMedia) {
            throw new \InvalidArgumentException('Le modèle doit gérer des médias.');
        }

        $media = $model->getFirstMedia($kind->collection());

        if ($media === null) {
            if ($model->getAttribute($kind->column()) !== null) {
                $model->forceFill([$kind->column() => null])->save();
            }

            return;
        }

        $payload = $this->payload($media);

        // La colonne est coupée avant le fichier : si la suppression du disque
        // échoue, aucune URL publique ne pointe vers un fichier manquant.
        $model->forceFill([$kind->column() => null])->save();
        $model->clearMediaCollection($kind->collection());

        $this->audit->record(
            $kind->deletedEvent(),
            $model,
            $payload,
            null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Media $media): array
    {
        return [
            'collection' => (string) $media->collection_name,
            'media_uuid' => (string) $media->uuid,
            'mime_type' => (string) $media->mime_type,
            'size' => (int) $media->size,
        ];
    }
}
