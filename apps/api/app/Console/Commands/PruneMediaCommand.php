<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Media\PhotoKind;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Purge des médias de staging orphelins (ticket #63).
 *
 * Un crash entre l'ajout en `*_staging` et la sauvegarde de la colonne laisse
 * un fichier et sa ligne. Le prochain upload de la même collection nettoie le
 * staging grâce à `singleFile`, mais un média jamais remplacé resterait sur le
 * disque. La purge quotidienne supprime ces brouillons au-delà d'un jour.
 */
class PruneMediaCommand extends Command
{
    protected $signature = 'media:prune
                            {--days=1 : Nombre de jours de conservation des brouillons}';

    protected $description = 'Supprime les médias de staging orphelins au-delà de la rétention';

    public function handle(): int
    {
        $days = filter_var(
            $this->option('days'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if ($days === false) {
            $this->error('Durée de rétention invalide : entier positif attendu.');

            return self::FAILURE;
        }

        $cutoff = now()->subDays($days);
        $deleted = 0;

        Media::query()
            ->whereIn('collection_name', PhotoKind::stagingCollections())
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($media) use (&$deleted): void {
                foreach ($media as $item) {
                    $item->delete();
                    $deleted++;
                }
            });

        Log::info('media.prune', [
            'days' => $days,
            'cutoff' => $cutoff->toDateTimeString(),
            'deleted' => $deleted,
        ]);

        $this->info(sprintf(
            '%d brouillon(s) de média supprimé(s) avant %s.',
            $deleted,
            $cutoff->toDateString(),
        ));

        return self::SUCCESS;
    }
}
