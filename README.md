# Payment webhook service

[![Tests](https://github.com/mintaraga/payment-webhook-service/actions/workflows/tests.yml/badge.svg)](https://github.com/mintaraga/payment-webhook-service/actions/workflows/tests.yml)

A focused Laravel 12 reference implementation for accepting authenticated payment notifications and recording each payment once. It uses a fictional webhook contract, original code, and synthetic fixtures. It does not integrate with any real financial provider or move money.

## Quick start

Requires PHP 8.3+, Composer, mbstring, and PDO SQLite.

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
# Generate your own random secret and set WEBHOOK_SECRET in .env.
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
php artisan serve
```

Run the feature tests with `composer test`. CI is configured for PHP 8.3 and 8.4 with SQLite plus PostgreSQL 16 on PHP 8.3.

## Example request

`POST /api/webhooks/payments` with the raw JSON body:

```json
{"event_id":"evt_001","type":"payment.succeeded","data":{"payment_id":"pay_001","amount_minor":1250,"currency":"USD"}}
```

Send `X-Webhook-Timestamp` (Unix seconds) and `X-Webhook-Signature` (`v1=` followed by lowercase hex HMAC-SHA256 of timestamp + "." + exact raw body). The same demo secret is used by the fictional sender and receiver.

```sh
# Set this environment variable to the demo secret from your .env.
export WEBHOOK_SECRET='replace-with-your-local-demo-secret'
body='{"event_id":"evt_001","type":"payment.succeeded","data":{"payment_id":"pay_001","amount_minor":1250,"currency":"USD"}}'
timestamp=$(date +%s)
signature=$(BODY="$body" TS="$timestamp" php -r 'echo "v1=".hash_hmac("sha256",getenv("TS").".".getenv("BODY"),getenv("WEBHOOK_SECRET"));')
curl -i http://127.0.0.1:8000/api/webhooks/payments \
  -H 'Content-Type: application/json' \
  -H "X-Webhook-Timestamp: $timestamp" \
  -H "X-Webhook-Signature: $signature" \
  --data-binary "$body"
```

## Design

```mermaid
flowchart TD
  A[Raw webhook] --> B[Size and HMAC verification]
  B -->|Invalid| C[Reject]
  B -->|Valid| D[Validate event]
  D --> E[Database transaction]
  E --> F[Unique event ID + payload hash]
  F --> G[Unique payment ID + amount and currency]
  G -->|Conflict| H[Rollback and return 409]
  G -->|Accepted or duplicate| I[Commit and return 200]
```

- Verify the **raw body**, not re-serialized JSON; reject missing or tampered signatures using constant-time comparison and a five-minute timestamp window.
- Database primary keys enforce uniqueness on both event ID and payment ID. A single transaction records the event and receipt; conflicting payment details roll back the event insert.
- An exact delivery retry returns `duplicate_event`; a new event for the same payment and amount/currency returns `duplicate_payment`. Event IDs reused with different bytes and payment IDs reused with conflicting details return HTTP 409.
- Integer minor units avoid floating-point amounts. This fictional contract accepts USD, EUR and IDR only, with positive amounts up to 10^12 minor units.
- Unexpected database errors are not acknowledged as success; callers can retry. Meaningful results are persisted, not just cached.

| HTTP | Outcome |
| --- | --- |
| 200 | recorded, duplicate_event, duplicate_payment |
| 401 | invalid signature or stale/future timestamp |
| 409 | event or payment ID conflict |
| 413 | payload exceeds 64 KiB |
| 422 | invalid or unsupported event |
| 503 | secret not configured |

## Scope and trade-offs

This is an inbound receipt-recording demo, not a ledger, payout system or bank reconciliation engine. It intentionally avoids queues and external side effects; if downstream processing is added, a transactional outbox and consumer-side idempotency would be appropriate. The event hash compares exact bytes: delivery retries must reproduce the original body. Signatures are valid only within the configured time window, and legitimate later retries require a freshly signed timestamp.

The database schema assumes one fictional provider; a multi-provider integration should namespace identifiers and use independent rotating secrets. Production deployment requires TLS, reverse-proxy body limits, rate limiting, secret management, audit monitoring, retention policies and concurrency/load tests. SQLite is suitable for the local demo; PostgreSQL is the additional database target. MySQL is deliberately not supported because its INSERT IGNORE semantics differ.

No company source code, customer records or real provider credentials are included.
