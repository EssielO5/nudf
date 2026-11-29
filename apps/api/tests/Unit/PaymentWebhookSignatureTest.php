<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Payments\PaymentRejected;
use App\Payments\PaymentWebhookSignature;
use PHPUnit\Framework\TestCase;

/**
 * Signature des webhooks de paiement (revue sécurité #82, ADR-032).
 */
class PaymentWebhookSignatureTest extends TestCase
{
    public function test_malformed_header_is_rejected_as_an_invalid_signature(): void
    {
        try {
            PaymentWebhookSignature::verify('{}', 't=123,s', 'secret', 300);
            $this->fail('Un en-tête malformé doit être refusé.');
        } catch (PaymentRejected $rejection) {
            $this->assertSame('PAYMENT_WEBHOOK_SIGNATURE_INVALID', $rejection->errorCode);
            $this->assertSame(401, $rejection->status);
        }
    }

    public function test_zero_tolerance_does_not_disable_the_timestamp_check(): void
    {
        $payload = '{}';
        $timestamp = time() - 3600;
        $signature = 't='.$timestamp.',s='.hash_hmac(
            'sha256',
            $timestamp.'.'.$payload,
            'secret',
        );

        try {
            PaymentWebhookSignature::verify($payload, $signature, 'secret', 0);
            $this->fail('Un timestamp hors tolérance doit être refusé.');
        } catch (PaymentRejected $rejection) {
            $this->assertSame('PAYMENT_WEBHOOK_SIGNATURE_INVALID', $rejection->errorCode);
            $this->assertSame(401, $rejection->status);
        }
    }

    public function test_a_valid_signature_is_accepted(): void
    {
        $payload = '{"ok":true}';
        $timestamp = time();
        $signature = 't='.$timestamp.',s='.hash_hmac(
            'sha256',
            $timestamp.'.'.$payload,
            'secret',
        );

        $this->assertSame(
            ['ok' => true],
            PaymentWebhookSignature::verify($payload, $signature, 'secret', 300),
        );
    }

    public function test_invalid_payload_with_a_valid_signature_is_rejected(): void
    {
        $payload = '{not-json';
        $timestamp = time();
        $signature = 't='.$timestamp.',s='.hash_hmac(
            'sha256',
            $timestamp.'.'.$payload,
            'secret',
        );

        try {
            PaymentWebhookSignature::verify($payload, $signature, 'secret', 300);
            $this->fail('Un payload illisible doit être refusé.');
        } catch (PaymentRejected $rejection) {
            $this->assertSame('PAYMENT_WEBHOOK_PAYLOAD_INVALID', $rejection->errorCode);
            $this->assertSame(400, $rejection->status);
        }
    }
}
