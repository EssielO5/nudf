<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Audit\AuditPayload;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Écriture groupée du journal d'audit (ticket #55, ADR-021 §3).
 *
 * Le job est mis en file après le commit de l'action métier : la requête HTTP
 * ne paie pas l'insertion, et un rollback ne laisse pas d'événement orphelin.
 * Le worker `queue:work` du service compose `worker` exécute l'insertion.
 *
 * Un lot peut contenir plusieurs lignes : `insert` les écrit en une seule
 * requête. Les producteurs actuels envoient une ligne par action.
 */
final class WriteAuditEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Nombre de tentatives avant passage en échec. */
    public int $tries = 3;

    /** Délai entre deux tentatives, en secondes. */
    public int $backoff = 5;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(public array $rows) {}

    public function handle(): void
    {
        self::insertRows($this->rows);
    }

    /**
     * Écriture immédiate, partagée par le job et les actions sensibles.
     *
     * Une révélation de PII ne doit pas dépendre d'un worker disponible : le
     * contrôleur appelle cette méthode avant de renvoyer les données. Le
     * nettoyage et la borne restent identiques à ceux du job.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function insertRows(array $rows): void
    {
        $rows = self::sanitizedRows($rows);

        if ($rows === []) {
            return;
        }

        DB::table('audit_events')->insert($rows);
    }

    /**
     * Dernier rempart de stockage : même un job dispatche directement avec du
     * JSON brut ne doit écrire ni secret, ni payload non borné, ni chaîne plus
     * longue que sa colonne.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function sanitizedRows(array $rows): array
    {
        $maxBytes = (int) config('audit.max_payload_bytes', 8192);

        return array_values(array_map(function (array $row) use ($maxBytes): array {
            $row['before'] = AuditPayload::ensure($row['before'] ?? null, $maxBytes);
            $row['after'] = AuditPayload::ensure($row['after'] ?? null, $maxBytes);

            foreach ([
                'actor_type' => 30,
                'type' => 80,
                'subject_type' => 40,
                'request_id' => 64,
                'ip_address' => 45,
                'user_agent' => 255,
            ] as $column => $maxLength) {
                if (array_key_exists($column, $row)) {
                    $value = $row[$column];
                    $row[$column] = is_string($value) ? AuditPayload::cleanString($value, $maxLength) : null;
                }
            }

            return $row;
        }, $rows));
    }

    /**
     * Trace l'échec sans recopier le payload ni le message d'exception, qui
     * peut contenir des bindings SQL avec des données métier sensibles. Le
     * payload reste disponible dans `failed_jobs`.
     */
    public function failed(\Throwable $exception): void
    {
        Log::critical('audit.write_failed', [
            'events' => count($this->rows),
            'types' => array_values(array_unique(array_column($this->rows, 'type'))),
            'exception' => $exception::class,
        ]);
    }
}
