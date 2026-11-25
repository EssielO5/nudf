<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Purge du journal d'erreurs (ticket #56, ADR-021).
 *
 * Supprime par lots les erreurs dont `occurred_at` est strictement antérieur
 * à la rétention de 90 jours. La durée n'est pas surchargeable en ligne de
 * commande : un opérateur ne doit pas pouvoir effacer une erreur récente par
 * erreur. La commande est idempotente et planifiée sans chevauchement.
 */
class PruneErrorsCommand extends Command
{
    /** Taille des lots supprimés, pour ne pas verrouiller toute la table. */
    private const BATCH_SIZE = 1000;

    protected $signature = 'errors:prune';

    protected $description = 'Supprime les erreurs de plus de 90 jours, sans toucher aux erreurs récentes';

    public function handle(): int
    {
        $days = (int) config('errors.retention_days', 90);

        if ($days < 1) {
            $this->error('Rétention du journal d\'erreurs invalide : nombre de jours entier positif attendu.');

            return self::FAILURE;
        }

        $cutoff = CarbonImmutable::now('UTC')->subDays($days);
        $deleted = 0;

        do {
            $batch = DB::table('error_events')
                ->where('occurred_at', '<', $cutoff)
                ->orderBy('id')
                ->limit(self::BATCH_SIZE)
                ->pluck('id');

            if ($batch->isEmpty()) {
                break;
            }

            $deleted += DB::table('error_events')->whereIn('id', $batch->all())->delete();
        } while ($batch->count() === self::BATCH_SIZE);

        try {
            Log::channel('errors')->info('errors.prune', [
                'days' => $days,
                'cutoff' => $cutoff->toDateTimeString(),
                'deleted' => $deleted,
            ]);
        } catch (Throwable) {
            // La purge est faite ; un canal de log indisponible ne doit pas
            // faire échouer la commande.
        }

        $this->info(sprintf(
            '%d erreur(s) supprimée(s) avant %s.',
            $deleted,
            $cutoff->toDateString(),
        ));

        return self::SUCCESS;
    }
}
