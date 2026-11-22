<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Analytics\DailyStatsAggregator;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Recalcule les agregats quotidiens depuis le journal d'analyse (ticket #48).
 *
 * Idempotent : l'agregation ecrit par `upsert` sur (restaurant, date). Une
 * seconde execution ne double aucun compteur. Par defaut, toutes les journees
 * presentes dans le journal sont recalculees pour absorber une annulation ou
 * un remboursement tardif.
 */
class AggregateAnalyticsCommand extends Command
{
    protected $signature = 'analytics:aggregate
                            {--date= : Recalculer une seule journee (YYYY-MM-DD)}';

    protected $description = 'Recalcule les agregats quotidiens par restaurant depuis les evenements d analyse';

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
            '%d journee(s) recalculee(s), %d ligne(s) ecrite(s).',
            $result['days'],
            $result['rows'],
        ));

        return self::SUCCESS;
    }
}
