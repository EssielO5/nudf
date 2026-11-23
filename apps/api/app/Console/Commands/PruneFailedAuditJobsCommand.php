<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Purge des jobs d'audit en échec (ticket #55).
 *
 * Le payload d'un job `WriteAuditEvent` contient la ligne d'audit complète,
 * donc l'IP et le user agent. On ne conserve pas ces données indéfiniment.
 * La purge est volontairement limitée aux jobs d'audit : la commande globale
 * `queue:prune-failed` supprimerait aussi les futurs échecs de paiement ou de
 * remboursement, qui peuvent être nécessaires à la réconciliation.
 *
 * La rétention est fixe (48 h) et non surchargeable en ligne de commande :
 * un opérateur ne doit pas pouvoir effacer une preuve d'échec récente.
 */
class PruneFailedAuditJobsCommand extends Command
{
    /** Rétention des jobs d'audit en échec, en heures. */
    private const RETENTION_HOURS = 48;

    protected $signature = 'audit:prune-failed';

    protected $description = 'Supprime les jobs WriteAuditEvent en échec depuis plus de 48 heures';

    public function handle(): int
    {
        $cutoff = CarbonImmutable::now('UTC')->subHours(self::RETENTION_HOURS);

        $deleted = DB::table('failed_jobs')
            ->where('failed_at', '<', $cutoff)
            ->where('payload', 'like', '%WriteAuditEvent%')
            ->delete();

        Log::info('audit.prune_failed', [
            'cutoff' => $cutoff->toDateTimeString(),
            'deleted' => $deleted,
        ]);

        $this->info(sprintf(
            '%d job(s) d\'audit en échec supprimé(s) avant %s.',
            $deleted,
            $cutoff->toDateTimeString(),
        ));

        return self::SUCCESS;
    }
}
