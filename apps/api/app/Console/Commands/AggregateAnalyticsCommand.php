<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Analytics\DailyStatsAggregator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Recalcule les agrégats quotidiens depuis le journal d'analyse (ticket #48).
 *
 * Idempotent : l'agrégation écrit par `upsert` sur (restaurant, date). Une
 * seconde exécution ne double aucun compteur. Par défaut, toutes les journées
 * présentes dans le journal sont recalculées pour absorber une annulation ou
 * un remboursement tardif.
 */
class AggregateAnalyticsCommand extends Command
{
    protected $signature = 'analytics:aggregate
                            {--date= : Recalculer une seule journée (YYYY-MM-DD)}';

    protected $description = 'Recalcule les agrégats quotidiens par restaurant depuis les événements d\'analyse';

    public function handle(DailyStatsAggregator $aggregator): int
    {
        $date = null;
        $rawDate = $this->option('date');

        if ($rawDate !== null) {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $rawDate);

            if ($parsed === false || $parsed->format('Y-m-d') !== (string) $rawDate) {
                $this->error('Date invalide : format attendu YYYY-MM-DD.');

                return self::FAILURE;
            }

            $date = CarbonImmutable::instance($parsed);
        }

        $result = $aggregator->rebuild($date);

        Log::info('analytics.aggregate', [
            'days' => $result['days'],
            'rows' => $result['rows'],
            'date' => $date?->toDateString(),
        ]);

        $this->info(sprintf(
            '%d journée(s) recalculée(s), %d ligne(s) écrite(s).',
            $result['days'],
            $result['rows'],
        ));

        return self::SUCCESS;
    }
}
