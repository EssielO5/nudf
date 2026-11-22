<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Purge des événements bruts d'analyse (ticket #48, revue sécurité).
 *
 * Les agrégats `restaurant_daily_stats` sont conservés : ils deviennent la
 * source historique au-delà de la rétention. La purge est la seule exception
 * documentée à l'append-only du journal.
 */
class PruneAnalyticsCommand extends Command
{
    protected $signature = 'analytics:prune
                            {--days= : Nombre de jours de rétention (défaut : configuration)}';

    protected $description = 'Supprime les événements d\'analyse bruts au-delà de la rétention, sans toucher aux agrégats';

    public function handle(): int
    {
        $rawDays = $this->option('days') ?? config('analytics.retention_days', 90);
        $days = filter_var(
            $rawDays,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );

        if ($days === false) {
            $this->error('Durée de rétention invalide : entier positif attendu.');

            return self::FAILURE;
        }

        $timezone = (string) config('analytics.timezone', 'Africa/Porto-Novo');
        $cutoff = CarbonImmutable::now($timezone)->subDays($days)->startOfDay()->utc();

        $deleted = DB::table('analytics_events')
            ->where('occurred_at', '<', $cutoff)
            ->delete();

        Log::info('analytics.prune', [
            'days' => $days,
            'cutoff' => $cutoff->toDateTimeString(),
            'deleted' => $deleted,
        ]);

        $this->info(sprintf(
            '%d événement(s) supprimé(s) avant %s.',
            $deleted,
            $cutoff->toDateString(),
        ));

        return self::SUCCESS;
    }
}
