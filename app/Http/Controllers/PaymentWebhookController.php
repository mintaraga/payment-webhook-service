<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\PaymentConflict;
use App\Services\PaymentEvent;
use App\Services\PaymentWebhook;
use App\Services\WebhookSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use JsonException;

final class PaymentWebhookController
{
    public function __invoke(
        Request $request,
        WebhookSignature $signature,
        PaymentWebhook $webhook,
    ): JsonResponse {
        $body = $request->getContent();
        if (strlen($body) > 65_536) {
            return response()->json(['error' => 'payload_too_large'], 413);
        }

        $secret = (string) config('webhook.secret');
        if ($secret === '') {
            return response()->json(['error' => 'webhook_unavailable'], 503);
        }

        if (!$signature->valid(
            $body,
            (string) $request->header('X-Webhook-Timestamp', ''),
            (string) $request->header('X-Webhook-Signature', ''),
            $secret,
            time(),
            (int) config('webhook.max_skew_seconds'),
        )) {
            return response()->json(['error' => 'invalid_signature'], 401);
        }

        try {
            $event = PaymentEvent::fromJson($body);
        } catch (JsonException | InvalidArgumentException) {
            return response()->json(['error' => 'invalid_event'], 422);
        }

        try {
            $outcome = $webhook->record($event, hash('sha256', $body));
        } catch (PaymentConflict) {
            return response()->json(['error' => 'identifier_conflict'], 409);
        }

        return response()->json(['status' => $outcome]);
    }
}
