<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Purge du journal d'audit métier (ticket #55, ADR-021).
 *
 * Seule exception documentée à l'append-only : supprime les événements dont
 * `occurred_at` est strictement antérieur à la rétention de 12 mois. La durée
 * n'est pas surchargeable en ligne de commande : un opérateur ne doit pas
 * pouvoir effacer une preuve récente par erreur. La commande est idempotente
 * et planifiée sans chevauchement.
 */
class PruneAuditCommand extends Command
{
    /** Taille des lots supprimés, pour ne pas verrouiller toute la table. */
    private const BATCH_SIZE = 1000;

    protected $signature = 'audit:prune';

    protected $description = 'Supprime les événements d\'audit de plus de 12 mois, sans toucher aux événements récents';

    public function handle(): int
    {
        $months = (int) config('audit.retention_months', 12);

        if ($months < 1) {
            $this->error('Rétention d\'audit invalide : nombre de mois entier positif attendu.');

            return self::FAILURE;
        }

        $cutoff = CarbonImmutable::now('UTC')->subMonths($months);
        $deleted = 0;

        // Le trigger append-only n'autorise la suppression que lorsque ce
        // drapeau de session est posé. Il est réinitialisé même en cas
        // d'échec, et disparaît avec la connexion CLI.
        DB::statement("SELECT set_config('nudutin.audit_prune', 'on', false)");

        try {
            do {
                $batch = DB::table('audit_events')
                    ->where('occurred_at', '<', $cutoff)
                    ->orderBy('id')
                    ->limit(self::BATCH_SIZE)
                    ->pluck('id');

                if ($batch->isEmpty()) {
                    break;
                }

                $deleted += DB::table('audit_events')->whereIn('id', $batch->all())->delete();
            } while ($batch->count() === self::BATCH_SIZE);
        } finally {
            DB::statement("SELECT set_config('nudutin.audit_prune', 'off', false)");
        }

        Log::info('audit.prune', [
            'months' => $months,
            'cutoff' => $cutoff->toDateTimeString(),
            'deleted' => $deleted,
        ]);

        $this->info(sprintf(
            '%d événement(s) d\'audit supprimé(s) avant %s.',
            $deleted,
            $cutoff->toDateString(),
        ));

        return self::SUCCESS;
    }
}
