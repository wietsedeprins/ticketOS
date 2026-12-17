# Changelog

Formaat gebaseerd op [Keep a Changelog](https://keepachangelog.com/nl/1.1.0/);
versies volgen sprints tot de eerste release.

## [Unreleased] — Sprint 3: Storefront, Checkout & Payments

### Toegevoegd
- **Storefront** (publiek, NL/FR/EN)
  - Marketplace, organisatorwebshop met branding (gevalideerde kleuren
    als CSS-variabelen), eventpagina met ticketselectie, checkout en
    orderpagina die de serverstatus pollt.
  - Eigen domeinen met DNS-TXT-verificatie en een `tls-allowed`-check
    voor on-demand TLS (`docs/DNS_TLS.md`).
- **Checkout en orders** (ADR-0013)
  - Eén idempotente call: reservatie, order met snapshots van prijs,
    korting, servicekost, btw en valuta, en betaling.
  - Btw- en kostentarieven per organisatie configureerbaar, nooit
    hardgecodeerd.
  - Expliciet toegestane gratis orders zonder betaling.
  - Per-organisator klanten en marketing-opt-in met vastgelegde consent.
- **Betalingen**
  - PSP-abstractie (`PaymentProvider`) met een ingebouwde sandbox-PSP:
    hosted checkout, ondertekende webhooks via de queue, asynchrone
    refunds, expiry. Geen echte geldstromen; live-modus geblokkeerd.
  - Betaalroutes per organisatie: TicketOS-platformaccount (A) of eigen
    account (B).
  - Webhooks met signature-validatie, uniek per provider-event-ID,
    retries, out-of-order-veilige statusspiegel en server-side
    statusfetch. Sync-job als vangnet.
  - Late en dubbele betalingen: opnieuw claimen of automatische
    unallocated refund.
- **Tickets:** uitgifte alleen na bevestigde betaling of gratis order,
  unieke ticketnummers, QR-tokens als HMAC (alleen hash bewaard),
  pdf-download via signed URL en bevestigingsmail met pdf.
- **Refunds en annulering:** volledig, per ticket of deelbedrag
  (`finance.manage`, `Idempotency-Key`), retry van mislukte refunds,
  annulering met volledige refund. Over-refund onmogelijk door een
  conditionele update.
- **Organisatorportaal:** tabblad Bestellingen met detail, refunds,
  annulering en mail opnieuw sturen.
- **API:** 25 nieuwe operaties (storefront, webhooks, orders, refunds,
  branding, domeinen, commerce-instellingen, betaalaccounts) in
  OpenAPI.
- **Commands:** `ticketos:orders-expire`, `ticketos:payments-sync`,
  `ticketos:domains-verify`, `ticketos:sandbox-psp`,
  `ticketos:payments-sandbox-setup`.
- **Demo:** `DemoCommerceSeeder` (platformaccount, org A op route A met
  branding en demotarieven, org B op route B).
- **Tests:** levenscyclus (success, failure, pending, timeout, expiry,
  retry), webhooks (dubbel, ongeldige signature, out-of-order,
  verwerkingsfout), prijs- en kortingsmanipulatie, volledige en
  gedeeltelijke sandboxrefunds, tenantisolatie, en echte parallelle
  processen voor dubbele webhooks en refunds.
- **Docs:** ADR-0013 (Proposed), `PAYMENT_LIFECYCLE.md`,
  `PSP_LEGAL_DEPENDENCIES.md`, `DNS_TLS.md`, Sprint 3-rapport en
  testplan.

### Gewijzigd
- Foutcode bij hergebruik van een idempotency key in orders en refunds
  is `idempotency_key_conflict`, zoals bij reservaties.
- Checkout met een Idempotency-Key die geen UUID is geeft een eigen,
  correcte melding (NL/FR/EN) in plaats van de melding van de
  reservatie-API.
- `.env.example`: storefront-, sandbox-PSP-, webhook- en
  commerce-variabelen.

### Beveiliging
- `guzzlehttp/guzzle` 8.7.0 → 8.8.1 (en `guzzlehttp/psr7` 3.6.1 → 3.7.0)
  voor GHSA-jxpx-53gf-mvvw.

### Niet in deze sprint
- Ledger, commissies, facturen, payouts en reconciliatie (Sprint 5).
- Ticket transfer, wallets en personalisatie (Sprint 4).
- Een concrete PSP-adapter (wacht op contractmodel en sandboxtoegang).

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
