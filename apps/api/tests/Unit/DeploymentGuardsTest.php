<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\DeploymentGuards;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Garde-fous de configuration de déploiement (revue sécurité #59).
 *
 * Le bootstrap refuse un mailer qui écrirait les jetons dans les logs et une
 * URL publique en HTTP en staging/production. Les valeurs locales restent
 * libres pour le développement.
 */
class DeploymentGuardsTest extends TestCase
{
    public function test_production_rejects_log_mailer(): void
    {
        $this->expectException(RuntimeException::class);

        DeploymentGuards::assertSecureMailTransport('production', 'log');
    }

    public function test_production_rejects_array_mailer(): void
    {
        $this->expectException(RuntimeException::class);

        DeploymentGuards::assertSecureMailTransport('production', 'array');
    }

    public function test_staging_rejects_a_missing_mailer(): void
    {
        $this->expectException(RuntimeException::class);

        DeploymentGuards::assertSecureMailTransport('staging', null);
    }

    public function test_production_accepts_a_real_mail_transport(): void
    {
        $this->expectNotToPerformAssertions();

        DeploymentGuards::assertSecureMailTransport('production', 'smtp');
    }

    public function test_local_accepts_the_log_mailer(): void
    {
        $this->expectNotToPerformAssertions();

        DeploymentGuards::assertSecureMailTransport('local', 'log');
    }

    public function test_production_rejects_an_http_app_url(): void
    {
        $this->expectException(RuntimeException::class);

        DeploymentGuards::assertHttpsUrl('production', 'APP_URL', 'http://api.example.test');
    }

    public function test_staging_rejects_an_http_frontend_url(): void
    {
        $this->expectException(RuntimeException::class);

        DeploymentGuards::assertHttpsUrl('staging', 'FRONTEND_URL', 'http://web.example.test');
    }

    public function test_production_rejects_a_missing_frontend_url(): void
    {
        $this->expectException(RuntimeException::class);

        DeploymentGuards::assertHttpsUrl('production', 'FRONTEND_URL', null);
    }

    public function test_production_accepts_an_https_url(): void
    {
        $this->expectNotToPerformAssertions();

        DeploymentGuards::assertHttpsUrl('production', 'APP_URL', 'https://api.example.test');
    }

    public function test_local_accepts_an_http_url(): void
    {
        $this->expectNotToPerformAssertions();

        DeploymentGuards::assertHttpsUrl('local', 'APP_URL', 'http://localhost:8000');
    }
}
