<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Garde-fous du mode démo (ADR-035, revue sécurité de 4a3166b).
 *
 * Couvre la Policy de souscription et le refus au démarrage de l'application,
 * pas seulement `DeploymentGuards` isolé.
 */
class DemoModeGuardsTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    protected function tearDown(): void
    {
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_only_the_owner_restaurateur_may_purchase_a_subscription(): void
    {
        $this->migrateAndSeedOnce();

        $owner = $this->trackAnalyticsUser(User::factory()->create(['role' => 'restaurant']));
        $other = $this->trackAnalyticsUser(User::factory()->create(['role' => 'restaurant']));
        $client = $this->trackAnalyticsUser(User::factory()->create(['role' => 'client']));
        $admin = $this->trackAnalyticsUser(User::factory()->create(['role' => 'admin']));

        $restaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'owner_id' => $owner->id,
        ]));

        $can = fn (User $user): bool => Gate::forUser($user)
            ->allows('purchaseSubscription', [Restaurant::class, $restaurant]);

        $this->assertTrue($can($owner));
        $this->assertFalse($can($other), 'Un autre restaurateur ne doit pas payer pour cette fiche.');
        $this->assertFalse($can($client));
        $this->assertFalse($can($admin));
    }

    public function test_the_application_refuses_to_boot_with_demo_in_staging_and_production(): void
    {
        foreach (['staging', 'production'] as $environment) {
            $this->app['env'] = $environment;
            config([
                'payments.provider' => 'demo',
                'mail.default' => 'smtp',
                'app.url' => 'https://app.example.test',
                'app.frontend_url' => 'https://app.example.test',
                'payments.return_url' => 'https://app.example.test/fr/paiement/retour',
                'payments.fedapay.secret_key' => 'sk_test',
                'payments.fedapay.webhook_secret' => 'wh_test',
            ]);

            try {
                (new AppServiceProvider($this->app))->boot();
                $this->fail('Le démarrage doit échouer en '.$environment.' avec le mode démo.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('PAYMENT_PROVIDER=demo est interdit', $exception->getMessage());
            }
        }
    }

    public function test_the_same_configuration_without_demo_does_not_trip_the_demo_guard(): void
    {
        $this->app['env'] = 'staging';
        config([
            'payments.provider' => 'fedapay',
            'mail.default' => 'smtp',
            'app.url' => 'https://app.example.test',
            'app.frontend_url' => 'https://app.example.test',
            'payments.return_url' => 'https://app.example.test/fr/paiement/retour',
            'payments.fedapay.secret_key' => 'sk_test',
            'payments.fedapay.webhook_secret' => 'wh_test',
        ]);

        try {
            (new AppServiceProvider($this->app))->boot();
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString('demo', $exception->getMessage());
        }

        $this->addToAssertionCount(1);
    }
}
