<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Audit\AuditRecorder;
use App\Models\Dish;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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

        $restaurant = $this->restaurantFor($model);
        $processed = $this->sanitizer->sanitize($file, $kind);

        try {
            return DB::transaction(function () use ($model, $restaurant, $processed, $kind): Media {
                // Un seul verrou par fiche sérialise les remplacements de la
                // couverture, du logo et des plats : sans lui, deux uploads
                // concurrents peuvent supprimer le staging de l'autre.
                $locked = Restaurant::query()
                    ->whereKey($restaurant->getKey())
                    ->lockForUpdate()
                    ->first();

                if (! $locked instanceof Restaurant) {
                    throw ImageRejected::storageFailed();
                }

                $target = $model instanceof Restaurant ? $locked : $model;
                $previous = $target->getFirstMedia($kind->collection());
                $previousPayload = $previous === null ? null : $this->payload($previous);

                $this->assertQuota($locked, $previous, $processed);

                $staging = null;

                try {
                    $staging = $target->addMedia($processed->path)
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
                    $this->deleteMediaQuietly($staging);
                    report($exception);

                    throw ImageRejected::storageFailed();
                }

                if (! $staging instanceof Media) {
                    throw ImageRejected::storageFailed();
                }

                try {
                    $target->forceFill([$kind->column() => MediaUrl::relative($staging)])->save();
                } catch (Throwable $exception) {
                    // La colonne publique n'a pas bougé : le nouveau média est
                    // retiré et l'ancien fichier reste servi par son URL.
                    $this->deleteMediaQuietly($staging);
                    report($exception);

                    throw ImageRejected::storageFailed();
                }

                if ($previous !== null && $previous->getKey() !== $staging->getKey()) {
                    try {
                        $previous->delete();
                    } catch (Throwable $exception) {
                        // La colonne pointe déjà sur le nouveau média : l'ancienne
                        // URL sera refusée par le contrôle de colonne même si le
                        // nettoyage du fichier a échoué.
                        report($exception);
                    }
                }

                $this->audit->record(
                    $kind->uploadedEvent(),
                    $target,
                    $previousPayload,
                    $this->payload($staging),
                );

                return $staging;
            });
        } finally {
            @unlink($processed->path);
        }
    }

    public function remove(Model $model, PhotoKind $kind): void
    {
        if (! $model instanceof HasMedia) {
            throw new \InvalidArgumentException('Le modèle doit gérer des médias.');
        }

        $restaurant = $this->restaurantFor($model);

        DB::transaction(function () use ($model, $restaurant, $kind): void {
            $locked = Restaurant::query()
                ->whereKey($restaurant->getKey())
                ->lockForUpdate()
                ->first();

            if (! $locked instanceof Restaurant) {
                throw ImageRejected::storageFailed();
            }

            $target = $model instanceof Restaurant ? $locked : $model;
            $media = $target->getFirstMedia($kind->collection());

            if ($media === null) {
                if ($target->getAttribute($kind->column()) !== null) {
                    $target->forceFill([$kind->column() => null])->save();
                }

                // Nettoie aussi un staging laissé par un crash antérieur.
                $target->clearMediaCollection($kind->stagingCollection());

                return;
            }

            $payload = $this->payload($media);

            // La colonne est coupée avant le fichier : si la suppression du
            // disque échoue, aucune URL publique ne pointe vers un fichier
            // manquant.
            $target->forceFill([$kind->column() => null])->save();
            $target->clearMediaCollection($kind->collection());
            $target->clearMediaCollection($kind->stagingCollection());

            $this->audit->record(
                $kind->deletedEvent(),
                $target,
                $payload,
                null,
            );
        });
    }

    private function restaurantFor(Model $model): Restaurant
    {
        if ($model instanceof Restaurant) {
            return $model;
        }

        if ($model instanceof Dish && $model->restaurant instanceof Restaurant) {
            return $model->restaurant;
        }

        throw new \InvalidArgumentException('Le modèle doit appartenir à un restaurant.');
    }

    /**
     * Vérifie le quota de la fiche sous le verrou de la transaction.
     */
    private function assertQuota(
        Restaurant $restaurant,
        ?Media $previous,
        ProcessedImage $processed,
    ): void {
        $max = (int) config('media.max_bytes_per_restaurant', 0);

        if ($max <= 0) {
            return;
        }

        $current = $this->currentBytes($restaurant);
        $previousBytes = $previous?->size ?? 0;

        if (($current - $previousBytes + $processed->size) > $max) {
            throw ImageRejected::quotaExceeded($max);
        }
    }

    private function currentBytes(Restaurant $restaurant): int
    {
        $restaurantMorph = (new Restaurant)->getMorphClass();
        $dishMorph = (new Dish)->getMorphClass();

        return (int) Media::query()
            ->whereIn('collection_name', PhotoKind::publicCollections())
            ->where(function ($query) use ($restaurant, $restaurantMorph, $dishMorph): void {
                $query->where(function ($query) use ($restaurant, $restaurantMorph): void {
                    $query->where('model_type', $restaurantMorph)
                        ->where('model_id', $restaurant->getKey());
                })->orWhere(function ($query) use ($restaurant, $dishMorph): void {
                    $query->where('model_type', $dishMorph)
                        ->whereIn('model_id', $restaurant->dishes()->withTrashed()->select('id'));
                });
            })
            ->sum('size');
    }

    private function deleteMediaQuietly(?Media $media): void
    {
        if ($media === null) {
            return;
        }

        try {
            $media->delete();
        } catch (Throwable $exception) {
            report($exception);
        }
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
