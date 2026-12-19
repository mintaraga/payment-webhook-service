<?php

declare(strict_types=1);

namespace App\Services;

final class WebhookSignature
{
    public function valid(
        string $body,
        string $timestamp,
        string $signature,
        string $secret,
        int $now,
        int $maxSkew,
    ): bool {
        if ($secret === '' || $maxSkew < 0 ||
            !preg_match('/\A[0-9]{10}\z/', $timestamp) ||
            !preg_match('/\Av1=[a-f0-9]{64}\z/', $signature) ||
            abs($now - (int) $timestamp) > $maxSkew) {
            return false;
        }

        $expected = 'v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        return hash_equals($expected, $signature);
    }
}
