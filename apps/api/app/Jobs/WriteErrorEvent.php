<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Observability\ErrorSanitizer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Écriture du journal d'erreurs (ticket #56, ADR-021 §3).
 *
 * Le job est mis en file par `ErrorRecorder` : la requête HTTP ne paie pas
 * l'insertion. Une même erreur (même empreinte) n'est écrite qu'une fois par
 * fenêtre d'échantillonnage. L'expurgation et la borne sont réappliquées ici :
 * un dispatch direct ne peut pas contourner l'invariant « aucun secret ».
 *
 * En cas d'échec d'écriture, le job ne relance pas et ne remonte pas
 * l'exception : le journal ne doit jamais provoquer une boucle de rapports ni
 * dégrader la réponse. Seul le fichier de log reçoit la classe de l'échec.
 */
final class WriteErrorEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Une erreur perdue vaut mieux qu'une boucle de réécriture. */
    public int $tries = 1;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(public array $rows) {}

    public function handle(): void
    {
        try {
            $rows = $this->sampledRows();

            if ($rows === []) {
                return;
            }

            DB::table('error_events')->insert($rows);
        } catch (Throwable $exception) {
            try {
                Log::channel('errors')->critical('errors.write_failed', [
                    'events' => count($this->rows),
                    'exception' => $exception::class,
                ]);
            } catch (Throwable) {
                // Le canal de secours ne doit pas faire échouer le job.
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sampledRows(): array
    {
        $window = (int) config('errors.sample_seconds', 60);
        $rows = [];

        foreach ($this->rows as $row) {
            $row = ErrorSanitizer::row($row);

            if ($window > 0) {
                try {
                    if (! Cache::add('errors:sampled:'.$row['fingerprint'], 1, $window)) {
                        continue;
                    }
                } catch (Throwable) {
                    // Cache indisponible : on enregistre plutôt que de perdre
                    // l'erreur. L'insertion reste bornée et expurgée.
                }
            }

            $rows[] = $row;
        }

        return $rows;
    }
}
