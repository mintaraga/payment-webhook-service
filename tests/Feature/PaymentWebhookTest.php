<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class PaymentWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'synthetic-test-secret-not-for-production';

    protected function setUp(): void
    {
        parent::setUp();
        config(['webhook.secret' => self::SECRET, 'webhook.max_skew_seconds' => 300]);
    }

    private function payload(string $event = 'evt_001', int|string $amount = 1250, string $payment = 'pay_001'): string
    {
        return json_encode([
            'event_id' => $event,
            'type' => 'payment.succeeded',
            'data' => ['payment_id' => $payment, 'amount_minor' => $amount, 'currency' => 'USD'],
        ], JSON_THROW_ON_ERROR);
    }

    private function send(string $body, ?int $timestamp = null, ?string $signedBody = null): TestResponse
    {
        $timestamp ??= time();
        $signature = 'v1='.hash_hmac('sha256', $timestamp.'.'.($signedBody ?? $body), self::SECRET);

        return $this->call('POST', '/api/webhooks/payments', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_WEBHOOK_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_WEBHOOK_SIGNATURE' => $signature,
        ], $body);
    }

    public function test_records_verified_payment(): void
    {
        $this->send($this->payload())->assertOk()->assertJson(['status' => 'recorded']);
        $this->assertDatabaseHas('payment_receipts', ['payment_id' => 'pay_001', 'amount_minor' => 1250, 'currency' => 'USD']);
        $this->assertDatabaseCount('webhook_events', 1);
    }

    public function test_exact_delivery_retry_is_idempotent(): void
    {
        $body = $this->payload();
        $this->send($body)->assertOk();
        $this->send($body)->assertOk()->assertJson(['status' => 'duplicate_event']);
        $this->assertDatabaseCount('payment_receipts', 1);
        $this->assertDatabaseCount('webhook_events', 1);
    }

    public function test_same_payment_from_another_event_is_not_booked_twice(): void
    {
        $this->send($this->payload())->assertOk();
        $this->send($this->payload('evt_002'))->assertOk()->assertJson(['status' => 'duplicate_payment']);
        $this->assertDatabaseCount('payment_receipts', 1);
        $this->assertDatabaseCount('webhook_events', 2);
    }

    public function test_event_id_reuse_with_changed_payload_is_rejected(): void
    {
        $this->send($this->payload())->assertOk();
        $this->send($this->payload(amount: 2000))->assertConflict();
        $this->assertDatabaseCount('payment_receipts', 1);
        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseHas('payment_receipts', ['amount_minor' => 1250]);
    }

    public function test_conflicting_payment_rolls_back_event(): void
    {
        $this->send($this->payload())->assertOk();
        $this->send($this->payload('evt_002', 2000))->assertConflict();
        $this->assertDatabaseCount('payment_receipts', 1);
        $this->assertDatabaseMissing('webhook_events', ['event_id' => 'evt_002']);
    }

    public function test_tampered_body_is_rejected_before_persistence(): void
    {
        $this->send($this->payload(amount: 2000), signedBody: $this->payload())->assertUnauthorized();
        $this->assertDatabaseCount('webhook_events', 0);
        $this->assertDatabaseCount('payment_receipts', 0);
    }

    public function test_old_and_future_timestamps_are_rejected(): void
    {
        $this->send($this->payload(), time() - 600)->assertUnauthorized();
        $this->send($this->payload(), time() + 600)->assertUnauthorized();
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_invalid_json_and_noninteger_amount_are_rejected(): void
    {
        $this->send('{not json}')->assertUnprocessable();
        $this->send($this->payload(amount: '1250'))->assertUnprocessable();
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_missing_secret_fails_closed(): void
    {
        config(['webhook.secret' => '']);
        $this->send($this->payload())->assertStatus(503);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_unsigned_delivery_is_rejected(): void
    {
        $this->postJson('/api/webhooks/payments', [])->assertUnauthorized();
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_oversized_payload_is_rejected(): void
    {
        $this->send(str_repeat('x', 65_537))->assertStatus(413);
        $this->assertDatabaseCount('webhook_events', 0);
    }
}
