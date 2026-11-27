<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Purge des emails en file en échec (revue sécurité #73).
 *
 * Le payload d'un job `SendQueuedMailable` contient l'adresse du destinataire
 * (PII) et l'identifiant de la commande. On ne conserve pas ces données
 * indéfiniment : la purge est limitée aux emails, car la commande globale
 * `queue:prune-failed` supprimerait aussi les échecs de paiement ou de
 * remboursement nécessaires à la réconciliation.
 *
 * La rétention est fixe (48 h) et non surchargeable en ligne de commande, pour
 * qu'un opérateur ne puisse pas effacer une preuve d'échec récente.
 */
class PruneFailedMailJobsCommand extends Command
{
    /** Rétention des emails en échec, en heures. */
    private const RETENTION_HOURS = 48;

    protected $signature = 'mail:prune-failed';

    protected $description = 'Supprime les emails en file en échec depuis plus de 48 heures';

    public function handle(): int
    {
        $cutoff = CarbonImmutable::now('UTC')->subHours(self::RETENTION_HOURS);

        $deleted = DB::table('failed_jobs')
            ->where('failed_at', '<', $cutoff)
            ->where('payload', 'like', '%SendQueuedMailable%')
            ->delete();

        Log::info('mail.prune_failed', [
            'cutoff' => $cutoff->toDateTimeString(),
            'deleted' => $deleted,
        ]);

        $this->info(sprintf(
            '%d email(s) en échec supprimé(s) avant %s.',
            $deleted,
            $cutoff->toDateTimeString(),
        ));

        return self::SUCCESS;
    }
}
