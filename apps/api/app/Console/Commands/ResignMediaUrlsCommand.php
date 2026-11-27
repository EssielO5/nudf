<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Dish;
use App\Models\Restaurant;
use App\Support\Media\MediaUrl;
use App\Support\Media\PhotoKind;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Régénère les URLs signées après une rotation d'APP_KEY (ticket #63).
 *
 * La signature média dérive d'APP_KEY par HKDF. Une rotation rend toutes les
 * anciennes URLs invalides ; cette commande réécrit les colonnes publiques
 * depuis les lignes `media`, sans toucher aux fichiers. Elle ignore les médias
 * qui ne sont pas référencés par leur colonne (orphelins) pour ne pas remplacer
 * une photo valide par une ligne survivante.
 */
class ResignMediaUrlsCommand extends Command
{
    protected $signature = 'media:resign';

    protected $description = 'Regénère les URLs signées des photos après une rotation d\'APP_KEY';

    public function handle(): int
    {
        $updated = 0;
        $skipped = 0;

        Media::query()
            ->whereIn('collection_name', PhotoKind::publicCollections())
            ->orderBy('id')
            ->chunkById(100, function ($media) use (&$updated, &$skipped): void {
                foreach ($media as $item) {
                    $kind = PhotoKind::fromCollection((string) $item->collection_name);
                    $model = $kind === null ? null : $this->parentModel($item);

                    if ($kind === null
                        || (! $model instanceof Restaurant && ! $model instanceof Dish)
                        || ! $this->isReferenced($model, $item, $kind)) {
                        $skipped++;

                        continue;
                    }

                    $model->forceFill([
                        $kind->column() => MediaUrl::relative($item),
                    ])->saveQuietly();

                    $updated++;
                }
            });

        $this->info(sprintf(
            '%d URL(s) régénérée(s), %d média(s) ignoré(s).',
            $updated,
            $skipped,
        ));

        return self::SUCCESS;
    }

    private function parentModel(Media $media): ?Model
    {
        $model = $media->model;

        if ($model instanceof Restaurant || $model instanceof Dish) {
            return $model;
        }

        // Le parent peut être soft-deleted : on le retrouve avecTrashed pour
        // que sa photo soit valide s'il est restauré plus tard.
        $class = $media->model_type;

        if (! is_string($class)
            || ! class_exists($class)
            || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        $query = $class::query();

        if (method_exists($class, 'withTrashed')) {
            $query->withTrashed();
        }

        $parent = $query->find($media->model_id);

        return $parent instanceof Model ? $parent : null;
    }

    private function isReferenced(Model $model, Media $media, PhotoKind $kind): bool
    {
        $current = $model->getAttribute($kind->column());

        if (! is_string($current) || $current === '') {
            return false;
        }

        $withoutSignature = strtok($current, '?');

        return $withoutSignature === MediaUrl::path($media);
    }
}
