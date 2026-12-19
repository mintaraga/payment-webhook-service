<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final readonly class PaymentEvent
{
    public function __construct(
        public string $eventId,
        public string $paymentId,
        public int $amountMinor,
        public string $currency,
    ) {}

    public static function fromJson(string $body): self
    {
        $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);

        if (!is_array($payload) || ($payload['type'] ?? null) !== 'payment.succeeded') {
            throw new InvalidArgumentException('Unsupported event.');
        }

        $eventId = $payload['event_id'] ?? null;
        $payment = $payload['data'] ?? null;
        $paymentId = is_array($payment) ? ($payment['payment_id'] ?? null) : null;
        $amount = is_array($payment) ? ($payment['amount_minor'] ?? null) : null;
        $currency = is_array($payment) ? ($payment['currency'] ?? null) : null;

        if (!self::validId($eventId) || !self::validId($paymentId) ||
            !is_int($amount) || $amount < 1 || $amount > 1_000_000_000_000 ||
            !is_string($currency) || !in_array($currency, ['USD', 'IDR', 'EUR'], true)) {
            throw new InvalidArgumentException('Invalid payment event.');
        }

        return new self($eventId, $paymentId, $amount, $currency);
    }

    private static function validId(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[A-Za-z0-9_-]{1,100}\z/', $id) === 1;
    }
}
