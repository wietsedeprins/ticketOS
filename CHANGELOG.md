# Changelog

Formaat gebaseerd op [Keep a Changelog](https://keepachangelog.com/nl/1.1.0/);
versies volgen sprints tot de eerste release.

## [Unreleased] — Sprint 0: Foundation & Developer Experience

### Toegevoegd
- Laravel 13 / PHP 8.4 backend als modular monolith (`backend/`).
- Versioned REST API `/api/v1` met uniforme success/error-envelopes,
  gelokaliseerde foutmeldingen (NL/FR/EN) en rate limiting.
- `GET /api/v1/health` (liveness) en `GET /api/v1/health/ready`
  (readiness: MariaDB, Redis, S3).
- Correlation ID-middleware; ID reist mee naar queued jobs en logs.
- Gestructureerde JSON-logs met redactie van gevoelige velden.
- Append-only `audit_logs` (model-guard + MariaDB-triggers) en `AuditLogger`.
- OpenAPI 3.1-contract `backend/openapi/v1.yaml` + contracttest.
- Ops-commando's `ticketos:queue-smoke` en `ticketos:scheduler-heartbeat`.
- Docker Compose: Nginx, PHP-FPM, queue worker, scheduler, MariaDB 11.4,
  Redis 7.4, Mailpit, SeaweedFS (S3), Vite-dev-servers. Alle images
  gepind op digest.
- Vue 3 / TypeScript / Tailwind workspaces: storefront, organizer,
  platform + `@ticketos/shared` (API-client, i18n, componenten).
- Flutter-app `apps/mobile` (API-client, l10n NL/FR/EN, statusscherm).
- GitHub Actions: backend, frontend, mobile, docker (compose smoke tests).
- Dependabot voor actions, composer, npm, pub, docker.
- ADR-template en ADR 0001–0010; lokale ontwikkelhandleiding.

### Gewijzigd
- `docs/CLAUDE.md` verplaatst naar repository-root (Architecture §16).
