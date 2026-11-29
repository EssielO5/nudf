<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\DeploymentGuards;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Garde-fous de paiement au démarrage (revue sécurité #82, ADR-032).
 */
class DeploymentGuardsPaymentTest extends TestCase
{
    public function test_local_and_testing_accept_the_fake_provider(): void
    {
        foreach (['local', 'testing'] as $environment) {
            DeploymentGuards::assertPaymentConfiguration(
                $environment,
                'fake',
                null,
                null,
                'sandbox',
                false,
                'http://localhost:3000/fr/paiement/retour',
            );
        }

        $this->addToAssertionCount(1);
    }

    public function test_staging_refuses_the_fake_provider(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PAYMENT_PROVIDER=fake est interdit');

        DeploymentGuards::assertPaymentConfiguration(
            'staging',
            'fake',
            'sk_test',
            'wh_test',
            'sandbox',
            false,
            'https://staging.example.test/fr/paiement/retour',
        );
    }

    public function test_production_refuses_the_fake_provider(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PAYMENT_PROVIDER=fake est interdit');

        DeploymentGuards::assertPaymentConfiguration(
            'production',
            'fake',
            'sk_live',
            'wh_live',
            'live',
            false,
            'https://app.example.test/fr/paiement/retour',
        );
    }

    public function test_staging_requires_the_fedapay_secret_key(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('FEDAPAY_SECRET_KEY est obligatoire');

        DeploymentGuards::assertPaymentConfiguration(
            'staging',
            'fedapay',
            '',
            'wh_test',
            'sandbox',
            false,
            'https://staging.example.test/fr/paiement/retour',
        );
    }

    public function test_staging_requires_the_webhook_secret(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('FEDAPAY_WEBHOOK_SECRET est obligatoire');

        DeploymentGuards::assertPaymentConfiguration(
            'staging',
            'fedapay',
            'sk_test',
            '   ',
            'sandbox',
            false,
            'https://staging.example.test/fr/paiement/retour',
        );
    }

    public function test_production_refuses_sandbox_without_the_explicit_flag(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('FEDAPAY_ENV=sandbox est interdit');

        DeploymentGuards::assertPaymentConfiguration(
            'production',
            'fedapay',
            'sk_live',
            'wh_live',
            'sandbox',
            false,
            'https://app.example.test/fr/paiement/retour',
        );
    }

    public function test_production_accepts_sandbox_with_the_explicit_flag(): void
    {
        DeploymentGuards::assertPaymentConfiguration(
            'production',
            'fedapay',
            'sk_test',
            'wh_test',
            'sandbox',
            true,
            'https://app.example.test/fr/paiement/retour',
        );

        $this->addToAssertionCount(1);
    }

    public function test_production_accepts_live_with_https_return_url(): void
    {
        DeploymentGuards::assertPaymentConfiguration(
            'production',
            'fedapay',
            'sk_live',
            'wh_live',
            'live',
            false,
            'https://app.example.test/fr/paiement/retour',
        );

        $this->addToAssertionCount(1);
    }

    public function test_deployed_environments_refuse_an_http_return_url(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PAYMENTS_RETURN_URL doit être une URL HTTPS');

        DeploymentGuards::assertPaymentConfiguration(
            'staging',
            'fedapay',
            'sk_test',
            'wh_test',
            'sandbox',
            false,
            'http://staging.example.test/fr/paiement/retour',
        );
    }

    public function test_unknown_provider_is_refused_even_in_local(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('PAYMENT_PROVIDER doit valoir fedapay ou fake');

        DeploymentGuards::assertPaymentConfiguration(
            'local',
            'stripe',
            null,
            null,
            'sandbox',
            false,
            'http://localhost:3000/fr/paiement/retour',
        );
    }
}
