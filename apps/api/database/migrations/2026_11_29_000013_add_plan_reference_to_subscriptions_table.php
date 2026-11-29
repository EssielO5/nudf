<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration : rattachement des abonnements aux plans (ticket #85, ADR-033).
 *
 * Additive : ajoute `plan_id` et `status`, rend l'ancien ENUM `plan` et
 * `ends_at` facultatifs, puis rattache les abonnements existants au plan
 * gratuit. Le nom et le prix du plan gratuit viennent de `config/plans.php`,
 * jamais d'une valeur en dur dans la migration. L'ancien ENUM reste en base
 * comme trace historique mais n'est plus lu par le domaine.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE subscriptions ADD COLUMN plan_id BIGINT NULL');
        DB::statement('ALTER TABLE subscriptions ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT \'active\'');
        DB::statement('ALTER TABLE subscriptions ALTER COLUMN plan DROP NOT NULL');
        DB::statement('ALTER TABLE subscriptions ALTER COLUMN ends_at DROP NOT NULL');
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS chk_subscriptions_period');
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT chk_subscriptions_period CHECK (ends_at IS NULL OR ends_at > starts_at)');
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT chk_subscriptions_status CHECK (status IN (\'trialing\', \'active\', \'past_due\', \'cancelled\', \'expired\'))');
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_plan_id_foreign FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE SET NULL');
        DB::statement('CREATE INDEX idx_subscriptions_plan ON subscriptions(plan_id)');

        $free = config('plans.free');

        if (! is_array($free) || ! isset($free['code'], $free['name'], $free['price'], $free['currency'], $free['period'])) {
            throw new RuntimeException('config/plans.php doit définir le plan gratuit.');
        }

        $now = now();
        $freeId = DB::table('plans')->where('code', $free['code'])->value('id');

        if ($freeId === null) {
            $freeId = DB::table('plans')->insertGetId([
                'code' => $free['code'],
                'name' => $free['name'],
                'price' => (int) $free['price'],
                'currency' => strtoupper((string) $free['currency']),
                'period' => (string) $free['period'],
                'limits' => json_encode((object) ($free['limits'] ?? []), JSON_THROW_ON_ERROR),
                'is_active' => (bool) ($free['is_active'] ?? true),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Un seul abonnement actif par fiche : les éventuels doublons
        // historiques sont désactivés avant la création de l'index unique.
        DB::statement("
            UPDATE subscriptions AS older
            SET is_active = FALSE,
                status = 'cancelled',
                ends_at = NULL,
                updated_at = ?
            WHERE older.is_active = TRUE
              AND older.deleted_at IS NULL
              AND EXISTS (
                  SELECT 1
                  FROM subscriptions AS newer
                  WHERE newer.restaurant_id = older.restaurant_id
                    AND newer.is_active = TRUE
                    AND newer.deleted_at IS NULL
                    AND newer.id > older.id
              )
        ", [$now]);

        DB::table('subscriptions')->update([
            'plan_id' => $freeId,
            'status' => DB::raw("CASE
                WHEN is_active = FALSE THEN 'cancelled'
                WHEN ends_at IS NOT NULL AND ends_at <= now() THEN 'expired'
                ELSE 'active'
            END"),
            'updated_at' => $now,
        ]);

        $missing = DB::table('restaurants')
            ->whereNull('deleted_at')
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw('1'))
                    ->from('subscriptions')
                    ->whereColumn('subscriptions.restaurant_id', 'restaurants.id')
                    ->where('subscriptions.is_active', true)
                    ->whereNull('subscriptions.deleted_at');
            })
            ->pluck('id');

        $rows = $missing->map(static fn ($restaurantId): array => [
            'restaurant_id' => $restaurantId,
            'plan' => null,
            'plan_id' => $freeId,
            'status' => 'active',
            'starts_at' => $now,
            'ends_at' => null,
            'is_active' => true,
            'payment_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        if ($rows !== []) {
            DB::table('subscriptions')->insert($rows);
        }

        DB::statement('CREATE UNIQUE INDEX subscriptions_active_restaurant_unique ON subscriptions(restaurant_id) WHERE is_active = TRUE AND deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS subscriptions_active_restaurant_unique');
        DB::statement('DROP INDEX IF EXISTS idx_subscriptions_plan');
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS subscriptions_plan_id_foreign');
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS chk_subscriptions_status');
        DB::statement('ALTER TABLE subscriptions DROP CONSTRAINT IF EXISTS chk_subscriptions_period');
        DB::statement('ALTER TABLE subscriptions DROP COLUMN IF EXISTS plan_id');
        DB::statement('ALTER TABLE subscriptions DROP COLUMN IF EXISTS status');

        DB::statement("UPDATE subscriptions SET plan = 'essentiel' WHERE plan IS NULL");
        DB::statement('ALTER TABLE subscriptions ALTER COLUMN plan SET NOT NULL');
        DB::statement('UPDATE subscriptions SET ends_at = starts_at + INTERVAL \'1 year\' WHERE ends_at IS NULL');
        DB::statement('ALTER TABLE subscriptions ALTER COLUMN ends_at SET NOT NULL');
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT chk_subscriptions_period CHECK (ends_at > starts_at)');
    }
};
