<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class PaymentWebhook
{
    public function record(PaymentEvent $event, string $payloadHash): string
    {
        return DB::transaction(function () use ($event, $payloadHash): string {
            // Uniqueness is enforced by the database, not a pre-insert lookup.
            $eventInserted = DB::table('webhook_events')->insertOrIgnore([
                'event_id' => $event->eventId,
                'payload_hash' => $payloadHash,
                'received_at' => now(),
            ]);

            if ($eventInserted === 0) {
                $existing = DB::table('webhook_events')->where('event_id', $event->eventId)->first();
                if (!$existing) {
                    throw new RuntimeException('Event insert was ignored unexpectedly.');
                }
                if (!hash_equals($existing->payload_hash, $payloadHash)) {
                    throw new PaymentConflict('Conflicting event identifier.');
                }

                return 'duplicate_event';
            }

            $paymentInserted = DB::table('payment_receipts')->insertOrIgnore([
                'payment_id' => $event->paymentId,
                'amount_minor' => $event->amountMinor,
                'currency' => $event->currency,
                'first_event_id' => $event->eventId,
                'recorded_at' => now(),
            ]);

            if ($paymentInserted === 1) {
                return 'recorded';
            }

            $existing = DB::table('payment_receipts')->where('payment_id', $event->paymentId)->first();
            if (!$existing) {
                throw new RuntimeException('Payment insert was ignored unexpectedly.');
            }
            if ((int) $existing->amount_minor !== $event->amountMinor ||
                $existing->currency !== $event->currency) {
                // Throwing rolls back the newly inserted event as well.
                throw new PaymentConflict('Conflicting payment identifier.');
            }

            return 'duplicate_payment';
        }, attempts: 3);
    }
}
