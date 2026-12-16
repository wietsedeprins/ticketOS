# Changelog

Formaat gebaseerd op [Keep a Changelog](https://keepachangelog.com/nl/1.1.0/);
versies volgen sprints tot de eerste release.

## [Unreleased] — Sprint 2: Events, Ticket Types & Inventory Engine

### Toegevoegd
- **Venues en events**
  - Venues en events met UTC-tijden plus IANA-tijdzone, vertalingen
    (NL/FR/EN) en toegangszones.
  - Een event-lifecycle als state machine: draft, scheduled, published,
    sales_paused, sold_out, completed, cancelled.
  - Gepland publiceren.
- **Ticketcatalogus**
  - Alle PRD-categorieën: early bird, regular, late, VIP, backstage,
    premium, groep, combi, gratis, dag, weekend, seizoen, abonnement,
    presale en membership.
  - Verkoopvensters, min/max per order, prijsregels met prioriteit en
    verborgen presale-types met een gehashte toegangscode.
- **Verkoopkanalen**
  - Elke organisatie krijgt standaardkanalen: marketplace,
    organizer_store, partner_api en box_office.
  - Promoties (percentage of vast bedrag) met een atomaire
    gebruikslimiet.
- **Centrale voorraad- en reservatie-engine** (ADR-0012)
  - Eén voorraad per ticket type voor alle kanalen.
  - Oververkoop wordt door de database geweigerd met de CHECK
    `reserved + sold <= total`.
  - Een vaste lockvolgorde en conditionele updates.
  - Idempotency via de header `Idempotency-Key`.
  - Server-side prijzen; clientbedragen worden genegeerd.
  - Expiry via de scheduler, precies één keer.
- **API:** 31 nieuwe operaties onder `/organizations/{org}/…` (OpenAPI
  bijgewerkt) en een rate limit op reservaties.
- **Organisatorportaal:** een tabblad Events, een eventpagina met
  lifecycle-knoppen en voorraadtellers, en formulieren voor events en
  ticket types.
- **Tests**
  - Echte parallelle concurrencytests (groep `concurrency`, 50–100
    processen).
  - Een HTTP-burstscript.
  - Tenantisolatietests voor alle nieuwe resources.
- **Demo-data:** synthetische demo-catalogus (`DemoCatalogSeeder`).

### Gewijzigd
- Transacties met row locks draaien op READ COMMITTED met retry
  (`RowLockingTransaction`). Zo voorkomen we MariaDB-fout 1020 onder
  `innodb_snapshot_isolation`.
- CI gebruikt MariaDB 13.1 en Redis 8.12, gelijk aan de lokale stack.
- Supportsessies krijgen `events.view` (read_only) en `events.manage`
  (read_write).
- `SPRINT_0_LOCAL_TESTING.md` is bijgewerkt: 14 migraties, MariaDB 13.1,
  275+ tests en aanmeldpagina's in de portalen.

### Beslissingen
- ADR-0012 (catalogus en voorraad-engine) is aanvaard door de
  producteigenaar (2026-12-16).

### Beveiliging
- Symfony-componenten `error-handler`, `http-foundation`, `http-kernel`,
  `mailer`, `mime` en `routing` zijn bijgewerkt van 7.4.26 naar 7.4.27.
  Dat lost 25 advisories op uit `composer audit` (2026-12-16).

## [Sprint 1] — Identity, Organizations & Multi-tenancy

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
