# Changelog

Formaat gebaseerd op [Keep a Changelog](https://keepachangelog.com/nl/1.1.0/);
versies volgen sprints tot de eerste release.

## [Unreleased] — Sprint 1: Identity, Organizations & Multi-tenancy

### Toegevoegd
- Registratie, login en logout (Sanctum SPA-sessie met CSRF),
  e-mailverificatie, wachtwoordreset, mobiele access/refresh-tokens met
  rotatie en hergebruikdetectie, sessie- en tokenbeheer.
- MFA-basis: TOTP met replaybescherming en herstelcodes. MFA is verplicht
  voor platformroutes en supportsessies.
- Organisaties met statusmachine, memberships (staff, partner, externe
  verkoper) en uitnodigingen (versturen, opnieuw versturen, intrekken,
  accepteren).
- RBAC op platform- en organisatieniveau met een permissioncatalogus in
  code (`ticketos:access-sync`), eigen org-rollen, least-privilege-regels
  en voorbereide eventscope.
- Tenantcontext uit membership, API-key of supportsessie, met een global
  scope die gesloten faalt.
- API-credentials met scopes, hash-opslag, rotatie met graceperiode,
  intrekking en `GET /integration/whoami`.
- Platform-supportmodus: reden, niveau, expiry, header per request,
  audit per request en een UI-banner.
- Audit voor gevoelige acties; org- en platform-auditlog-endpoints.
- Ledenexport (CSV, queued, beschermd tegen formula-injectie).
- Web-UI: organisatorportaal (auth, organisaties, leden, uitnodigingen,
  API-sleutels) en platformconsole (MFA-login, supportsessies), i18n
  NL/FR/EN.
- Commando's `ticketos:platform-role` en `ticketos:support-expire`.
- ADR-0011, rol-/rechtenmatrix, tenantbeveiligingsrapport en de Sprint
  1-rapporten.

### Gewijzigd
- ADR-0004 aanvaard (Sanctum, geen SSO bij lancering).
- OpenAPI-contract `1.0.0-sprint1` (55 operaties).
- Docker Compose: `MARIADB_AUTO_UPGRADE` voor bestaande volumes.
- TypeScript gepind op 6.x tot typescript-eslint TS 7 ondersteunt.

### Beveiliging
- Autorisatie loopt vóór validatie in tenant-FormRequests.
- Een verlopen CSRF-token geeft de foutcode `csrf_token_mismatch`.

## [Sprint 0] — Foundation & Developer Experience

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
