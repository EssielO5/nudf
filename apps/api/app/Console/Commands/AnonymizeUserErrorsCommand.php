<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Audit\AuditRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Anonymisation ciblée des erreurs d'un utilisateur (ticket #58, RGPD).
 *
 * Détache les lignes de `error_events` du compte : `user_id` passe à null, le
 * reste de la ligne (déjà expurgé) est conservé pour le diagnostic. La table
 * n'a pas de clé étrangère, donc l'opération vaut aussi pour un compte déjà
 * supprimé. Commande console seulement : aucune route HTTP ne modifie le
 * journal, qui reste en lecture seule pour l'application. Idempotente ; une
 * trace d'audit garde le nombre de lignes détachées, jamais leur contenu.
 */
class AnonymizeUserErrorsCommand extends Command
{
    protected $signature = 'errors:anonymize-user {user : Identifiant numérique du compte}';

    protected $description = 'Détache du compte les erreurs du journal (user_id à null), sans supprimer les lignes';

    public function handle(AuditRecorder $audit): int
    {
        $raw = (string) $this->argument('user');

        if (preg_match('/^[1-9][0-9]{0,18}$/', $raw) !== 1) {
            $this->error('Identifiant de compte invalide : entier positif attendu.');

            return self::FAILURE;
        }

        $userId = (int) $raw;

        $count = DB::table('error_events')
            ->where('user_id', $userId)
            ->update(['user_id' => null, 'updated_at' => now()]);

        $audit->errorEventsAnonymized($userId, $count);

        $this->info($count.' erreur(s) détachée(s) du compte.');

        return self::SUCCESS;
    }
}
