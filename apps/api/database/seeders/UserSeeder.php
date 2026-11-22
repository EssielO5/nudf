<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Concerns\RefusesNonLocalEnvironment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    use RefusesNonLocalEnvironment;

    /** Un propriétaire par restaurant de démonstration (#49). */
    public const OWNER_COUNT = 50;

    /** Clients de démonstration pour les parcours de commande. */
    public const CLIENT_COUNT = 20;

    public function run(): void
    {
        $this->guardDemoSeed();
        $this->migrateLegacyAccounts();

        $this->upsertUser(
            'admin@demo.nudutin.test',
            'Nùdutin Admin',
            'admin',
            null,
        );

        for ($i = 1; $i <= self::OWNER_COUNT; $i++) {
            $this->upsertUser(
                sprintf('owner%d@demo.nudutin.test', $i),
                sprintf('Restaurateur Démo %02d', $i),
                'restaurant',
                $this->demoPhone(100 + $i),
            );
        }

        for ($i = 1; $i <= self::CLIENT_COUNT; $i++) {
            $this->upsertUser(
                sprintf('client%d@demo.nudutin.test', $i),
                sprintf('Client Démo %02d', $i),
                'client',
                $this->demoPhone(200 + $i),
            );
        }
    }

    /**
     * Reprise d'une base de démonstration existante : les anciens seeds
     * utilisaient `ownerN@restaurant.bj` et `clientN@gmail.com`, qui peuvent
     * ressembler à de vrais emails. On les renomme vers le domaine réservé
     * `.test` sans perdre leurs données liées (favoris, conversations).
     */
    private function migrateLegacyAccounts(): void
    {
        // L'admin historique devient l'admin de démonstration courant s'il
        // n'existe pas déjà, pour ne pas dupliquer le compte ni son mot de
        // passe local.
        $legacyAdmin = User::where('email', 'admin@nudf.bj')->first();
        if ($legacyAdmin !== null) {
            $adminEmail = 'admin@demo.nudutin.test';
            $legacyAdmin->forceFill([
                'email' => User::where('email', $adminEmail)->exists()
                    ? sprintf('legacy-admin-%d@demo.nudutin.test', $legacyAdmin->id)
                    : $adminEmail,
                'phone' => $this->demoPhone(1000 + $legacyAdmin->id),
            ])->save();
        }

        $legacyEmails = [];

        for ($i = 1; $i <= 50; $i++) {
            $legacyEmails[sprintf('owner%d@restaurant.bj', $i)] = sprintf('legacy-owner-%d', $i);
        }

        for ($i = 1; $i <= 20; $i++) {
            $legacyEmails[sprintf('client%d@gmail.com', $i)] = sprintf('legacy-client-%d', $i);
        }

        foreach ($legacyEmails as $legacyEmail => $prefix) {
            $user = User::where('email', $legacyEmail)->first();

            if ($user === null) {
                continue;
            }

            $user->forceFill([
                'email' => sprintf('%s-%d@demo.nudutin.test', $prefix, $user->id),
                'phone' => $this->demoPhone(1000 + $user->id),
            ])->save();
        }

        // Comptes déjà repris lors d'un seed antérieur : on aligne aussi leur
        // téléphone fictif sur le préfixe courant.
        foreach (User::where('email', 'like', 'legacy-%@demo.nudutin.test')->get() as $legacy) {
            $legacy->forceFill([
                'phone' => $this->demoPhone(1000 + $legacy->id),
            ])->save();
        }
    }

    private function upsertUser(
        string $email,
        string $name,
        string $role,
        ?string $phone,
    ): void {
        $user = User::firstOrNew(['email' => $email]);

        $user->forceFill([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'role' => $role,
            'email_verified_at' => now(),
        ]);

        // Le mot de passe n'est posé qu'à la création : un seed rejoué ne
        // réécrit pas le hash (et donc ne casse pas une session locale).
        if (! $user->exists) {
            $user->password = Hash::make('password');
        }

        $user->save();
    }

    private function demoPhone(int $suffix): string
    {
        // Préfixe national 00, non attribué au Bénin (le plan réel est 01) :
        // le numéro est visiblement fictif et non appelable.
        return sprintf('+22900%08d', $suffix);
    }
}
