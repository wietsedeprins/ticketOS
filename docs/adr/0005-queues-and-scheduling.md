# ADR-0005: Queues en scheduler op Redis

- **Status:** Accepted
- **Datum:** 2026-12-12
- **Gerelateerd:** Architecture §2, §6, §15; CLAUDE.md §6

## Beslissing

- Laravel Queues met de Redis-driver (`QUEUE_CONNECTION=redis`); aparte
  `queue`-container (`php artisan queue:work`, `--tries=3`, backoff,
  `--max-time` zodat workers periodiek herstarten).
- Scheduler als aparte `scheduler`-container (`php artisan schedule:work`).
  Productie: één scheduler-instantie, taken met `withoutOverlapping()` /
  `onOneServer()` waar relevant.
- Mislukte jobs in `failed_jobs` (database), dagelijks gepruned na 30 dagen.
- Context (correlation ID, later tenant-ID) reist mee in de job-payload via
  Laravel Context en wordt in de worker hersteld.
- Kritieke jobs (reservatie-expiry, ticketuitgifte, webhooks) worden
  idempotent ontworpen; dat is een eis voor Sprint 2+.
- Operationele checks: `php artisan ticketos:queue-smoke` (end-to-end probe
  met correlation-ID-controle) en `ticketos:scheduler-heartbeat` (elke
  minuut, schrijft tijdstempel in cache).

## Alternatieven

Laravel Horizon is een optie voor dashboards/autoscaling zodra queue-volume
dat vraagt; niet nodig in Sprint 0. SQS/RabbitMQ voegen infra toe zonder
huidige noodzaak.

## Gevolgen

Redis wordt een kritieke afhankelijkheid (readiness check `redis` is
critical). Productie heeft persistentie (AOF) en monitoring van queue depth
en failed jobs nodig.
