# Sprint 0 — Foundation & Developer Experience: rapport

- **Datum:** 2026-12-12
- **Branch:** `claude/zealous-cerf-2dbawz` (de sessie mag enkel naar deze branch pushen; zie §9)
- **Scope:** reproduceerbare technische basis; geen ticketverkoop, PSP, login of offline-scanning (CLAUDE.md §22)

## 1. Uitgangssituatie (audit)

De repository bevatte enkel `README.md` (titel) en `docs/` met
`CLAUDE.md`, PRD, Architecture, Database en API-document. Geen code,
Docker of CI; niets om te behouden behalve de documentatie. `CLAUDE.md` is
naar de root verplaatst (Architecture §16); de inhoud is ongewijzigd.

## 2. Opgeleverde features

**Backend (`backend/`, Laravel 13.46 / PHP 8.4)**
- Modular-monolith-structuur (`app/Domain`, `app/Infrastructure`,
  `app/Http`, `app/Support`), eerste module `Audit`.
- Versioned API: `routes/api.php` mount `routes/api/v1.php` onder `/api/v1`.
- `GET /api/v1/health` (liveness) en `GET /api/v1/health/ready` (readiness
  met DB, Redis, S3; 503 bij kritieke uitval; geen interne details).
- Uniform success/error-envelope (`ApiResponse`), `ApiExceptionRenderer`
  voor alle exceptions op `/api/*` (401/403/404/405/422/429/500/…), nooit
  stacktraces of SQL — ook niet met `APP_DEBUG=true`. Domeinfouten via
  `ApiException`.
- Correlation ID-middleware (valideert inkomende ID, anders UUID), echo in
  response-header en `meta`; reist via Laravel Context mee naar jobs en logs.
- Gestructureerde JSON-logs op stderr met `service`, `environment`,
  `correlation_id`; redactie van wachtwoorden/tokens/kaartdata.
- Locale-onderhandeling NL/FR/EN (`Accept-Language`), vertaalde
  API-foutmeldingen.
- Security headers op API-responses, rate limiters `api` en `health`,
  `Model::shouldBeStrict()` buiten productie, lokale disk serveert geen
  bestanden.
- Append-only `audit_logs` (ULID `public_id`, redacted snapshots, IP/UA
  via hidden Context) met model-guard en MariaDB-triggers.
- Ops: `ticketos:queue-smoke`, `ticketos:scheduler-heartbeat` (elke
  minuut), dagelijks prunen van failed jobs.
- OpenAPI 3.1-contract `backend/openapi/v1.yaml` + `OpenApiContractTest`.

**Docker (`docker-compose.yml`, `infra/docker/`)**
- Services: `nginx` 1.28, `app` (PHP-FPM 8.4), `queue`, `scheduler`,
  `mariadb` 11.4, `redis` 7.4, `mailpit`, `s3` (SeaweedFS) + `s3-init`,
  `frontend` (Node 22, drie Vite-servers). Allemaal met healthchecks,
  images gepind op digest, poorten enkel op 127.0.0.1.
- PHP-Dockerfile met targets `development` en `production`; de
  `app`-container installeert `vendor/` en genereert `APP_KEY` bij eerste
  start; queue/scheduler wachten op een gezonde `app`.
- Nginx JSON-access-logs met correlation ID, pad zonder querystring.
- MariaDB: utf8mb4, UTC, strict mode; aparte `ticketos_testing`-database.

**Frontend (npm workspaces)**
- `apps/storefront`, `apps/organizer`, `apps/platform` (Vue 3.5, TS 6.0,
  Tailwind 4, Vite 8, vue-router 5) + `packages/shared` (typed API-client,
  `ApiError`, DTO's, i18n NL/FR/EN, `AppShell`, `LocaleSwitcher`,
  `ApiStatusCard` met loading/error/success-states).
- ESLint (flat, `no-explicit-any` = error), vue-tsc, Vitest.

**Mobiel (`apps/mobile`, Flutter 3.50.3 / Dart 3.14.3)**
- Feature-first structuur, `ApiClient` (correlation ID, foutmapping),
  `AppConfig` via `--dart-define`, rollen-enum, gen-l10n NL/FR/EN,
  statusscherm met retry.

**CI (`.github/workflows`)**: `backend`, `frontend`, `mobile`, `docker`
(compose vanaf schone checkout + smoke tests + productie-image), plus
Dependabot.

**Documentatie**: README, `docs/LOCAL_DEVELOPMENT.md`, ADR-template +
ADR 0001–0010, CHANGELOG, dit rapport en `SPRINT_0_LOCAL_TESTING.md`.

## 3. Belangrijkste gewijzigde/nieuwe bestanden

| Gebied | Bestanden |
| --- | --- |
| Backend-code | `backend/app/**` (o.a. `Http/Middleware/*`, `Exceptions/ApiExceptionRenderer.php`, `Http/Responses/ApiResponse.php`, `Infrastructure/Health/**`, `Domain/Audit/**`, `Support/{Correlation,Logging}/**`, `Jobs/QueueSmokeJob.php`, `Console/Commands/*`), `bootstrap/app.php`, `routes/{api.php,api/v1.php,web.php,console.php}` |
| Backend-config | `config/{health,ticketos}.php` (nieuw), `config/{app,logging,database,filesystems}.php`, `.env.example`, `phpunit.xml`, `composer.json/lock`, `lang/{nl,fr,en}/errors.php` |
| Migraties | `database/migrations/2026_12_12_000100_create_audit_logs_table.php` (+ Laravel-standaard users/cache/jobs) |
| Tests | `backend/tests/**` (10 bestanden) |
| Contract | `backend/openapi/v1.yaml` |
| Docker | `docker-compose.yml`, `.env.example`, `.dockerignore`, `infra/docker/{php,nginx,mariadb,seaweedfs,node}/**` |
| Frontend | `package.json`, `package-lock.json`, `eslint.config.js`, `tsconfig.base.json`, `apps/{storefront,organizer,platform}/**`, `packages/shared/**` |
| Mobiel | `apps/mobile/**` |
| CI | `.github/workflows/*.yml`, `.github/dependabot.yml` |
| Docs | `README.md`, `CHANGELOG.md`, `CLAUDE.md` (verplaatst), `docs/LOCAL_DEVELOPMENT.md`, `docs/adr/*`, `docs/sprints/*` |

## 4. Migraties

| Migratie | Inhoud |
| --- | --- |
| `0001_01_01_000000_create_users_table` | Laravel-standaard (`users`, `password_reset_tokens`, `sessions`); wordt in Sprint 1 aangepast aan Database §2 |
| `0001_01_01_000001_create_cache_table` | Laravel-standaard |
| `0001_01_01_000002_create_jobs_table` | `jobs`, `job_batches`, `failed_jobs` |
| `2026_12_12_000100_create_audit_logs_table` | `audit_logs` (Database §13) + triggers `audit_logs_block_update/delete` op MariaDB. FK op `organization_id` volgt in Sprint 1 |

Getest: `migrate` op lege database, `migrate:rollback`, opnieuw `migrate`.

## 5. Testresultaten

Omgeving: cloud-sandbox (Linux x86_64), Docker Engine 29.9.3, Compose
v5.7.1; containers zoals in `docker-compose.yml`. Host-tools: Node 22.23,
Flutter 3.50.3.

| # | Commando | Omgeving | Exit | Resultaat |
| --- | --- | --- | --- | --- |
| 1 | `docker compose config -q` | host | 0 | **PASS** |
| 2 | `docker compose build app` (target `development`) | host | 0 | **PASS** |
| 3 | `docker compose down -v` → verse `backend/.env` → `docker compose up -d --wait --wait-timeout 300` | host | 0 | **PASS** — 9 services healthy in ±28 s, `s3-init` Exited (0), `APP_KEY` automatisch gegenereerd |
| 4 | `php artisan migrate --force` / `migrate:rollback` / `migrate` op lege DB | `app` | 0 | **PASS** — 4 migraties |
| 5 | `curl /api/v1/health` | via Nginx | 0 | **PASS** — 200, envelope + `X-Correlation-ID` |
| 6 | `curl /api/v1/health/ready` | via Nginx | 0 | **PASS** — 200, database/redis/storage `ok` |
| 7 | `docker compose stop mariadb` + readiness | via Nginx | — | **PASS** — 503, `database: fail`, geen interne details; na herstart 200 |
| 8 | `curl` onbekende route met `Accept-Language: nl` en eigen correlation ID | via Nginx | 0 | **PASS** — 404, NL-bericht, ID geëchood en in Nginx-log |
| 9 | `php artisan ticketos:queue-smoke` | `app` + `queue` (Redis) | 0 | **PASS** — job door worker verwerkt, correlation ID gelijk |
| 10 | Scheduler-logs | `scheduler` | — | **PASS** — heartbeat elke minuut |
| 11 | `Mail::raw` + Mailpit-API | `app` → `mailpit` | 0 | **PASS** — 1 bericht ontvangen |
| 12 | `Storage::disk('s3')` put/get/delete | `app` → `s3` | 0 | **PASS** |
| 13 | Raw SQL `UPDATE audit_logs` | `mariadb` | 1 (verwacht) | **PASS** — `ERROR 1644 … append-only` |
| 14 | `php artisan test` | `app`, MariaDB `ticketos_testing`, Redis | 0 | **PASS** — 58 tests, 167 assertions |
| 15 | `vendor/bin/pint --test` | host en `app` | 0 | **PASS** |
| 16 | `composer validate --strict`, `composer audit` | host | 0 | **PASS** — geen advisories |
| 17 | `npx @redocly/cli@2.91.0 lint openapi/v1.yaml` | host | 0 | **PASS** — valide, 2 bewuste warnings (localhost-server, ongebruikt `apiKey`-schema voor Sprint 1) |
| 18 | `npm run lint` | host | 0 | **PASS** |
| 19 | `npm run typecheck` | host | 0 | **PASS** (na fix: aparte `tsconfig.node.json` voor `vite.config.ts`) |
| 20 | `npm test` | host | 0 | **PASS** — 14 tests (shared 11, apps 3×1) |
| 21 | `npm run build` (productie, 3 apps) | host | 0 | **PASS** |
| 22 | `npm run check` (lint+typecheck+test+build) | `frontend`-container | 0 | **PASS** |
| 23 | Playwright/Chromium op :5173/:5174/:5175 (locale fr-BE) | host → containers | 0 | **PASS** — titels FR, "L'API est opérationnelle", 0 consolefouten |
| 24 | `npm audit --omit=dev --audit-level=high` | host | 0 | **PASS** — 0 kwetsbaarheden in runtime-deps |
| 25 | `flutter analyze` | host | 0 | **PASS** — No issues found |
| 26 | `flutter test` | host | 0 | **PASS** — 8 tests (na fix van een echte retry-bug, zie §8) |
| 27 | `dart format lib test` | host | 0 | **PASS** |
| 28 | `docker build --target production …` | sandbox | 1 | **BLOCKED in sandbox** (Composer-downloads van GitHub geblokkeerd door de sandboxproxy) — **PASS in CI** (job `docker`: image gebouwd en `php artisan --version` → Laravel 13.46.0) |
| 29 | GitHub Actions: Backend, Frontend, Mobile, Docker | GitHub-hosted `ubuntu-24.04` | 0 | **PASS** op `bee6a70` (zie §9); eerste run op `ea752e6`: Docker **FAIL** → opgelost |
| 30 | Flutter build voor iOS/Android-toestel | — | — | **NOT RUN** — geen Android SDK/Xcode in deze omgeving |

## 6. Docker-instructies

Zie `docs/sprints/SPRINT_0_LOCAL_TESTING.md` (stap-voor-stap met
verwachte resultaten) en `docs/LOCAL_DEVELOPMENT.md` (referentie, reset,
troubleshooting). Kort:

```bash
cp backend/.env.example backend/.env
```

```bash
docker compose up -d --build --wait
```

```bash
docker compose exec app php artisan migrate
```

## 7. Accounts

Geen applicatie-accounts in Sprint 0 (geen login). Local-only
servicecredentials (MariaDB, S3) staan in `docs/LOCAL_DEVELOPMENT.md` §5.

## 8. Fouten gevonden en opgelost tijdens de sprint

- Flutter `SystemStatusScreen`: de retry-knop gaf een `Future` terug aan
  `setState` (assertion error). Gevonden door widgettest, opgelost.
- Flutter localization: `Locale nl` niet ondersteund door Cupertino-
  delegate → `GlobalMaterialLocalizations.delegates` (meervoud).
- Locale en security headers werden niet toegepast op 404's van
  onbekende routes (middleware enkel in `api`-groep) → globaal gemaakt.
- Compose-ontwerp: `app`, `queue` en `scheduler` zouden bij een verse clone
  tegelijk `composer install` draaien → enkel `app` bootstrapt, de andere
  wachten op `app: healthy`.
- Nginx-log bevatte het herschreven pad `/index.php` → echt pad zonder
  querystring.

## 9. Git, push en PR

- **Branch:** `claude/zealous-cerf-2dbawz` → `origin` (push bevestigd)
- **Commits:** `50c4a05` backend · `9bc1830` docker · `52cddf9` frontend ·
  `d8ed0b3` mobile · `a91feba` ci · `ea752e6` docs · `bee6a70` ci-fix ·
  plus deze rapportupdate
- **PR:** https://github.com/wietsedeprins/ticketOS/pull/1 (open, mergeable;
  niet gemerged — merge vraagt akkoord van de eigenaar)
- **CI op `bee6a70`:** Backend ✅ (composer validate/audit, OpenAPI-lint,
  Pint, migrate/rollback/migrate, 58 tests) · Frontend ✅ (npm audit, lint,
  typecheck, tests, build) · Mobile ✅ (format, analyze, test) · Docker ✅
  (compose vanaf schone checkout, alle 9 services healthy, migraties op
  lege DB, smoke tests incl. queue, 58 tests in de container, productie-
  image gebouwd en gestart)
- **CI-fout onderweg:** run op `ea752e6` — job Docker faalde: images werden
  gebouwd vóór `HOST_UID`/`HOST_GID` in `.env` stonden, waardoor de
  container-user (UID 1000) niet in de checkout (UID 1001) kon schrijven
  (`vendor does not exist and could not be created`). Oplossing in
  `bee6a70`: omgeving voorbereiden vóór de build. De lokale handleiding had
  de juiste volgorde al.

## 10. Open punten en risico's

| # | Punt | Impact | Voorstel |
| --- | --- | --- | --- |
| 1 | **ADR-0004 authenticatie staat op Proposed** | Blokkeert Sprint 1 | Eigenaar beslist (voorstel: Sanctum first-party + kortlevende mobiele tokens + `api_credentials`) |
| 2 | Larastan/PHPStan niet toegevoegd | Minder statische analyse | Installatie faalde in de sandbox (GitHub-downloads geblokkeerd); toevoegen in Sprint 1 vanaf een normale machine of via CI |
| 3 | PHP-extensies `intl` en `bcmath` ontbreken in de basisimage | Nodig voor valuta-/getalnotatie | `install-php-extensions intl bcmath` toevoegen wanneer nodig (ADR-0008) |
| 4 | `users`-tabel is nog Laravel-standaard | Database §2 vraagt `public_id`, `status`, `locale`, MFA-velden | Sprint 1 (Identity) |
| 5 | GitHub Actions gepind op major tags, niet op SHA | Supply-chain-risico | SHA-pinning via Dependabot/Renovate in Sprint 1 |
| 6 | 5 *moderate* npm-advisories in dev-tooling (`@vue/test-utils` → `js-beautify` → `glob`/`minimatch`) | Alleen dev/test, niet in bundles | Opvolgen via Dependabot; geen `--force`-fix (breaking) |
| 7 | Aparte sprintbranch niet mogelijk | Werkwijze vraagt sprintbranch | Deze sessie mag enkel naar `claude/zealous-cerf-2dbawz` pushen |
| 8 | Audit-triggers vereisen `TRIGGER`-privilege bij migratie | Productie-DB-rechten | Opnemen in deploymentrunbook (ADR-0007) |
