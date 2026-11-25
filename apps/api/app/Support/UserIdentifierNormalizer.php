<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Alignement des identifiants historiques sur le format d'authentification
 * (revue sécurité #59).
 *
 * Les requêtes normalisent les emails en minuscules et les téléphones au
 * format canonique. Une base antérieure peut contenir l'autre forme : sans
 * cette reprise, un compte `Victim@Example.com` devient invisible pour la
 * connexion et peut être doublé par une inscription en minuscules.
 *
 * La mise à jour est volontairement faite sans modèle Eloquent : aucun hook
 * de rôle, d'audit ou de notification ne doit se déclencher pendant une
 * migration. Une collision canonique fait échouer la transaction de migration
 * plutôt que de fusionner silencieusement deux comptes.
 */
final class UserIdentifierNormalizer
{
    public static function normalizeAll(): void
    {
        DB::table('users')
            ->select('id', 'email')
            ->whereNotNull('email')
            ->chunkById(200, static function ($users): void {
                foreach ($users as $user) {
                    $normalized = self::email((string) $user->email);

                    if ($normalized !== $user->email) {
                        DB::table('users')
                            ->where('id', $user->id)
                            ->update(['email' => $normalized]);
                    }
                }
            });

        DB::table('users')
            ->select('id', 'phone')
            ->whereNotNull('phone')
            ->chunkById(200, static function ($users): void {
                foreach ($users as $user) {
                    $normalized = self::phone((string) $user->phone);

                    if ($normalized !== $user->phone) {
                        DB::table('users')
                            ->where('id', $user->id)
                            ->update(['phone' => $normalized]);
                    }
                }
            });
    }

    public static function email(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function phone(string $phone): ?string
    {
        $normalized = PhoneNumber::normalize($phone);

        return $normalized === '' ? null : $normalized;
    }
}
