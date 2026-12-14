# Sprint 1 — Identity, Organizations & Multi-tenancy: rapport

- **Datum:** 2026-12-14
- **Branch:** `claude/zealous-cerf-2dbawz` (de sessie mag enkel naar deze branch pushen)
- **Scope:** veilige identiteit, organisaties, rollen, tenantisolatie,
  API-credentials, audit en platform-supportmodus. Geen ticketverkoop,
  PSP of scanning.
- **Architectuurbesluit:** [ADR-0011](../adr/0011-identity-rbac-and-support-mode.md)
  (status *Proposed*, wacht op akkoord van de eigenaar). Het bouwt voort
  op ADR-0004 (Sanctum, geen SSO; aanvaard 2026-12-13).
- **Opgeleverd bij deze sprint:**
  - [Rol-/rechtenmatrix](../security/ROLE_PERMISSION_MATRIX.md)
  - [Tenantbeveiligingsrapport](../security/TENANT_SECURITY_REPORT.md)
  - [Lokale testhandleiding](SPRINT_1_LOCAL_TESTING.md)

## 1. Uitgangssituatie en plan

Startpunt was Sprint 0 (PR wietsedeprins/ticketOS#1): health, logging,
correlation ID, append-only `audit_logs`, OpenAPI-basis en Docker/CI.
Daarbij hoorde een Laravel-standaard `users`-tabel zonder authenticatie.

Het plan liep in deze volgorde, met per laag tests:
1. schema;
2. domeinmodules;
3. middleware en tenantcontext;
4. controllers, FormRequests, policies en resources;
5. tests (cross-tenant eerst);
6. web-UI;
7. documentatie.

Belangrijkste risico's en de aanpak per risico:
- **Tenantlek via `organization_id` uit de request.** De context komt
  alleen uit de membership, de API-key of de supportsessie. Daarnaast is
  er een global scope. Elke tenantroute heeft een negatieve test.
- **Privilege-escalatie bij het toekennen van rollen.** Je kunt alleen
  rechten geven die je zelf hebt. Ook geldt een regel voor de laatste
  owner.
- **Validatie vóór autorisatie, waardoor schema-info lekte.** Opgelost met
  `authorize()` in elke tenant-FormRequest.
- **Supportmodus als achterdeur.** Supporttoegang vraagt MFA, een
  expliciete sessie met reden en expiry, een header per request en een
  audit per request.

## 2. Opgeleverde features

**Identity (`app/Domain/Identity`)**
- Registratie, login en logout via de Sanctum SPA-sessie (cookie + CSRF).
  Mobiele tokens: `tkos_pat_`, 15 minuten geldig, met refresh `tkos_rt_`,
  rotatie en detectie van hergebruik per tokenfamilie.
- E-mailverificatie met een getekende link. Wachtwoordreset met
  generieke antwoorden, zodat bestaande accounts niet te achterhalen zijn.
  Na een reset worden alle API-tokens van de gebruiker ingetrokken.
- Sessiebeheer: actieve tokens en toestellen bekijken en intrekken, of
  alles in één keer intrekken.
- Rate limits op login, registratie, reset en MFA. Accountstatus
  (`active`/`suspended`) wordt bij elke request gecontroleerd.
- **MFA-basis:** TOTP (RFC 6238) met een versleuteld secret,
  replaybescherming per tijdstap (laatst gebruikte stap in Redis) en 8 gehashte
  herstelcodes (aantal configureerbaar).
  Setup/confirm/disable via de API. MFA is **verplicht voor alle
  platformroutes en supportsessies**. Wat nog ontbreekt, staat in
  ADR-0011 §Gevolgen.

**Organizations (`app/Domain/Organizations`)**
- Organisaties: aanmaken (status `pending`), lezen, bijwerken en een
  statusmachine (`pending → active ⇄ suspended → archived`) via het
  platform.
- Memberships van drie soorten: `staff`, `partner` en `external_seller`.
  Ze kunnen geschorst, heractiveerd en ingetrokken worden. De laatste
  owner is beschermd, en je kunt je eigen membership niet wijzigen.
- Uitnodigingen:
  - token-hash, expiry en rollen per uitnodiging;
  - opnieuw versturen roteert het token; intrekken is mogelijk;
  - accepteren vereist een geverifieerd e-mailadres dat gelijk is aan
    het uitgenodigde adres;
  - accepteren is idempotent en race-veilig (row lock).
- Ledenexport als CSV: een queued job, tenantgebonden storage-path, en
  bescherming tegen formula-injectie.

**Authorization / RBAC (`app/Domain/Authorization`)**
- De permissioncatalogus staat in code (`PermissionCatalog`) en wordt
  naar de DB gesynchroniseerd met `ticketos:access-sync`. Er zijn geen
  hardcoded rolchecks in controllers.
- Rollen op platform- en organisatieniveau. Systeemrollen zijn
  onaanpasbaar. Organisaties kunnen eigen rollen definiëren met
  least-privilege-controles. Eventscope bestaat al als kolom en
  catalogusvlag (`event_scopable`); de events zelf volgen in Sprint 2.
- Partners en externe ticketverkopers krijgen alleen rollen die voor hun
  soort zijn toegestaan; `staff_only`-permissions zijn voor hen
  geblokkeerd.
- Laravel-policies voor Organization, Membership, Invitation,
  ApiCredential, Role, SupportSession en AuditLog.

**Tenancy (`app/Domain/Tenancy`)**
- Request-scoped `TenantContext`, gezet door `ResolveTenantContext`.
  `ResetTenantContext` is global middleware, zodat er geen lek tussen
  requests in queue workers of Octane kan ontstaan.
- De global scope `BelongsToOrganization` faalt gesloten: zonder context
  geeft hij geen rijen terug.

**API-credentials (`app/Domain/ApiCredentials`)**
- Formaat `tkos_<env>_<12>_<48>`. Alleen de SHA-256-hash wordt bewaard.
  De sleutel is één keer zichtbaar.
- Scopes uit de catalogus, met default deny: een route zonder
  `scope:`-declaratie weigert elke key.
- Optionele expiry; `last_used_at` wordt gethrottled bijgewerkt.
- Rotatie met een optionele graceperiode, en intrekking.
- Endpoint `GET /integration/whoami`.

**Audit (`app/Domain/Audit`)**
- Gevoelige acties worden gelogd, zonder secrets of tokens. Dat geldt
  voor:
  - login en logout, ook mislukte pogingen;
  - wachtwoord en MFA;
  - organisaties, memberships, rollen en uitnodigingen;
  - API-keys, exports, platformrollen en supportsessies.
- Organisatie-auditlog (`GET /organizations/{id}/audit-logs`) en
  platform-auditlog, beide cursor-paginated.

**Supportmodus (`app/Domain/SupportAccess`)**
- Starten vraagt een platformpermission, MFA, een reden (≥ 15 tekens),
  een organisatie, een niveau (`read_only`/`read_write`) en een duur
  (maximum 120 minuten). Daaruit volgen start, einde en expiry.
- Toegang alleen met de header `X-Support-Session`. Elke request wordt
  geauditeerd als `support.request`, ook de geweigerde. In `read_only`
  is schrijven geblokkeerd. Responses dragen de headers
  `X-TicketOS-Support-*`.
- Expiry gebeurt bij elke request en via de scheduler
  (`ticketos:support-expire`, elke minuut).
- **UI-indicator:** `SupportModeBanner` (role=status) met organisatie,
  niveau, reden, aftelling en een stopknop. De banner staat op elke
  pagina van de platformconsole en blijft zichtbaar na het verlopen.

**Web (Vue 3)**
- Gedeeld:
  - API-client met CSRF-cookieflow en één retry bij 419;
  - typed DTO's en een sessie-composable;
  - componenten `LoginForm` (met MFA-stap), `ErrorAlert` en
    `SupportModeBanner`;
  - i18n NL/FR/EN.
- Organisatorportaal: login, registratie, wachtwoord vergeten/reset,
  e-mailbevestiging, organisaties, leden, uitnodigingen (met
  acceptatiepagina) en API-sleutels (eenmalig tonen).
- Platformconsole: login met MFA, organisatieoverzicht, supportsessie
  starten en de organisatie bekijken in supportmodus.
- Tokens staan niet in localStorage: de SPA gebruikt een httpOnly
  sessiecookie.

**Ops-commando's:** `ticketos:access-sync`, `ticketos:platform-role` en
`ticketos:support-expire`.

## 3. Belangrijkste gewijzigde/nieuwe bestanden

Diff t.o.v. `main`: 211 bestanden (Sprint 1-code plus deze documentatie).

| Gebied | Bestanden |
|---|---|
| Domein | `backend/app/Domain/{Identity,Organizations,Authorization,Tenancy,ApiCredentials,SupportAccess,Audit}/**` (46) |
| HTTP | `backend/app/Http/{Controllers/Api/V1,Middleware,Requests,Resources,Support}/**` (51), `backend/app/Policies/*` (7) |
| Routes/config | `backend/routes/api/v1.php`, `routes/console.php`, `config/ticketos.php`, `config/sanctum.php`, `bootstrap/app.php`, `.env.example` |
| Data | 7 migraties, `database/factories/*`, `database/seeders/DatabaseSeeder.php` |
| i18n | `backend/lang/{nl,fr,en}/{auth,auth_mail,errors,organizations,api_credentials,support}.php` |
| Tests | `backend/tests/Feature/{Auth,Organizations,ApiCredentials,Platform,Tenancy,Audit}`, `tests/Unit/Authorization`, `tests/Concerns` |
| Contract | `backend/openapi/v1.yaml` (55 operaties, `1.0.0-sprint1`) |
| Web | `packages/shared/src/**`, `apps/organizer/src/**`, `apps/platform/src/**`, plus tests |
| Infra | `docker-compose.yml` (`MARIADB_AUTO_UPGRADE`), `package.json` (TS-pin) |
| Docs | ADR-0011, ADR-index, `docs/security/*`, `TICKETOS_DATABASE.md`, `TICKETOS_API.md`, `app/Domain/README.md`, dit rapport, de testhandleiding, `CHANGELOG.md` |

## 4. Migraties

| Migratie | Inhoud |
|---|---|
| `2026_12_14_000100_create_personal_access_tokens_table` | Sanctum-tokens (met `expires_at`) |
| `2026_12_14_000200_extend_users_for_identity` | `public_id`, `phone`, `status`, `locale`, `mfa_enabled`, versleuteld `mfa_secret`, `mfa_confirmed_at`, versleutelde gehashte `mfa_recovery_codes`, `last_login_at` |
| `…000300_create_organizations_and_memberships_tables` | `organizations` (status, land, tijdzone, valuta), `organization_memberships` (soort, status; uniek per org en user) |
| `…000400_create_rbac_tables` | `permissions`, `roles` (scope, systeemvlag, org-FK), `role_permissions`, `membership_roles` (optionele `event_id`), `user_platform_roles` |
| `…000500_create_organization_invitations_tables` | uitnodigingen (token-hash uniek, expiry, status) en hun rollen |
| `…000600_create_api_credentials_table` | prefix uniek, hash, scopes (JSON), expiry, rotatie, intrekking |
| `…000700_create_support_tokens_and_exports_tables` | `support_sessions`, `refresh_tokens` (`family_id`, hash, `used_at` voor hergebruikdetectie), `data_exports`; `audit_logs` krijgt de organisatie-FK plus `support_session_id` en `actor_credential_id` |

Alle migraties hebben foreign keys, unieke constraints en indexen, en
een werkende `down()`. CI bewijst `migrate → rollback → migrate`.
Tenantgebonden tabellen hebben `organization_id` met een FK.

## 5. Testresultaten

Omgeving: Docker Compose op Linux (sandbox), containers van deze branch.
Test-DB MariaDB 13.1 `ticketos_testing`, Redis 8.

| # | Commando | Exit | Resultaat |
|---|---|---|---|
| 1 | `docker compose exec -T app php artisan test` | 0 | **186 passed, 1880 assertions**, 0 failed, 0 skipped |
| 2 | `php vendor/bin/pint --test` (in `backend/`, host-PHP; containerpad niet schrijfbaar in sandbox) | 0 | passed |
| 3 | `npx --yes @redocly/cli@2.91.0 lint openapi/v1.yaml` | 0 | valid; 2 warnings (localhost-server-URL; verify-endpoint alleen 302) |
| 4 | `docker compose exec -T frontend npm run check` | 0 | lint, typecheck en build van 4 workspaces OK; Vitest: shared 26, storefront 1, organizer 6, platform 4 |
| 5 | `flutter analyze && flutter test && dart format --set-exit-if-changed .` (Flutter 3.50.3, host) | 0 | analyze clean, 8 tests, 0 wijzigingen (mobiel ongewijzigd) |
| 6 | Handleiding §7 letterlijk uitgevoerd tegen `localhost:8080` | — | alle verwachte statussen (zie hieronder) |
| 7 | E2E via de Vite-proxy `:5174` (curl met cookie-jar) | — | csrf 204, login 200, `/me` alleen org A, org B-leden 404, logout zonder CSRF 419 |

Verdeling van test 1 over de suites:

| Suite | Tests |
|---|---|
| CrossTenantIsolation | 42 |
| RoleBoundaries (matrix van 9 rollen × 11 acties) | 17 |
| Invitation | 9 |
| ApiCredential | 10 |
| SupportMode | 10 |
| OrganizationLifecycle | 8 |
| Auth | 16 |
| Mfa | 4 |
| Audit | 9 |
| PermissionCatalog | 6 |
| MemberExport | 3 |
| OpenApiContract | 5 |
| Overige Sprint 0-suites | rest |

Handmatig geverifieerd (test 6):

| Scenario | Resultaat |
|---|---|
| Token-login | OK |
| Org B-leden met token van A | 404 |
| `organization_id`/`X-Organization-Id` van B op een URL van A | antwoordt met *Demo Festival A* |
| API-key `whoami` | 200 |
| Key op `/members` | 403 |
| Support-login met TOTP, sessie starten | OK |
| Org lezen met supportheader | 200 + `X-TicketOS-Support-*`-headers |
| Org lezen zonder supportheader | 404 |
| PATCH in `read_only` | 403 |
| Sessie beëindigen | 200 |
| `ticketos:support-expire` | OK |
| Auditrijen | `support_session.started` / `support.request` / `support_session.ended` aanwezig |

**NOT RUN:**
- **Echte parallelle concurrency-tests** (meerdere processen die
  tegelijk dezelfde uitnodiging accepteren of dezelfde laatste owner
  wijzigen). De code gebruikt `lockForUpdate`, en sequentiële
  idempotency is getest, maar parallelle uitvoering is niet bewezen.
- **Externe pentest.**
- **Visuele browsertest met screenshots.** De flows zijn via de API en
  Vitest (component- en routertests) gedekt.
- **CI-run op deze commit:** zie §9.

## 6. Docker-instructies

Zie [`SPRINT_1_LOCAL_TESTING.md`](SPRINT_1_LOCAL_TESTING.md). Kort:

1. `cp backend/.env.example backend/.env`
2. `docker compose up -d --wait`
3. `docker compose exec app php artisan migrate --seed`

> ⚠️ `docker compose down -v` wist alle lokale data: database, Redis, S3
> en `node_modules`.

Nieuw ten opzichte van Sprint 0:
- MariaDB 13.1 met automatische volume-upgrade;
- de Sanctum stateful domains voor de Vite-poorten;
- de scheduler draait nu ook `ticketos:support-expire`.

## 7. Accounts (synthetisch, alleen lokaal)

Wachtwoord `TicketOS-demo-2026`.

| Organisatie | Accounts |
|---|---|
| Demo Festival A | `owner.a@`, `admin.a@`, `events.a@`, `scanner.a@`, `partner.a@` (partner), `seller.a@` (externe verkoper) |
| Demo Club B | `owner.b@` |
| Platform (MFA-secret `JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP`) | `superadmin@` en `support@` |

Alle adressen eindigen op `@example.test`. De seeder weigert te draaien
in `production`.

## 8. Fouten gevonden en opgelost tijdens de sprint

| Fout | Gevonden door | Oplossing |
|---|---|---|
| Validatie liep vóór autorisatie: een onbevoegde kreeg 422 met veldinfo in plaats van 403 | RoleBoundariesTest | `authorize()` in alle tenant-FormRequests |
| TOTP-code kon binnen hetzelfde venster herbruikt worden | MfaTest | `verifyKeyNewer` met de laatst gebruikte stap; nieuwe stap opgeslagen |
| Key-rotatie zonder body gaf 500 (operator-precedence) | ApiCredentialTest | Gevalideerde input, expliciete default |
| Verlopen CSRF-token gaf generiek 419 zonder foutcode | E2E | `csrf_token_mismatch` + i18n; de client vernieuwt de cookie en probeert één keer opnieuw |
| E-mailkolom in de ledenexport was niet beschermd tegen CSV-formula-injectie | Diffreview | `safeCell()`; `MemberExportTest` faalt zonder de fix |
| Lokale `.env.example` gaf API-keys met marker `live`, en een test codeerde `tkos_live_` hard | Diffreview | Voorbeeld op `test`; de test volgt de config (geslaagd met `live` en met `test`) |
| RBAC-module heette `Access`, maar die naam is in `app/Domain/README.md` gereserveerd voor toegangscontrole/scanning (Sprint 4) | Review | Hernoemd naar `Authorization` (alleen een refactor) |

## 9. Git, push en PR

- **Branch:** `claude/zealous-cerf-2dbawz`.
- **Commits (Sprint 1):**
  - `dd15d64` TS-pin
  - `441b385` ADR-0004 aanvaard
  - `870075e` MariaDB-upgrade
  - `c0937e1` identity-backend
  - `ee347eb` tests
  - `313b464` OpenAPI
  - `9f6367d` merge van de remote branch (zonder inhoudelijke wijziging)
  - `7db2dd9` CSRF-foutcode
  - `eb51fa5` web-UI
  - `19fc1e1` rename naar Authorization
  - `a8c203d` CSV-fix
  - de documentatiecommit
- **Force-push:** niet gebruikt. Een eerdere poging werd geweigerd;
  de remote-wijzigingen zijn gemerged en daarna normaal gepusht.
- **Push- en PR-status:** zie het eindverslag van de sessie. Dit bestand
  wordt niet na de push herschreven om een niet-bevestigde status te
  claimen.

## 10. Open punten en risico's

| # | Punt | Impact | Voorstel |
|---|---|---|---|
| 1 | ADR-0011 staat op *Proposed* | Fundamentele keuzes (rollenmodel, supportmodus, org-status `pending`) | Akkoord van de eigenaar vragen |
| 2 | Dependabot heeft compose opgetrokken naar MariaDB 13.1, Redis 8 en Node 26; CI en ADR-0008 noemen 11.4, 7.4 en Node 22 | Verschil tussen lokaal en CI | Kiezen en ADR-0008 bijwerken. Het voorstel is CI gelijk te trekken met compose na een LTS-check (MariaDB 13.1 is geen LTS) |
| 3 | Parallelle concurrency-tests NOT RUN | Race-veiligheid berust op `lockForUpdate` plus sequentiële tests | Multi-process-test toevoegen (pcntl of parallel-HTTP) in Sprint 2 samen met de voorraadtests |
| 4 | Geen MFA-self-service-UI (API bestaat) | Platformaccounts moeten MFA via de API of de seed instellen | Instellingenpagina met QR-code en herstelcodes (zie ADR-0011) |
| 5 | MFA-resterend: WebAuthn/passkeys, MFA afdwingbaar per organisatie, step-up voor gevoelige org-acties, herstel via support | Volledige MFA buiten scope | In ADR-0011 als concrete backlog vastgelegd |
| 6 | Flutter: geen mobiele login | Backend (tokens + refresh) is klaar | Sprint met scanner-app; tokens in secure storage |
| 7 | Laravel-validatieberichten NL/FR niet volledig vertaald (foutcodes en domeinmeldingen wel) | Gemengde taal bij veldfouten | Laravel-lang-pakket of eigen vertalingen |
| 8 | Eventscope bij rollen heeft nog geen events-tabel/FK | `membership_roles.event_id` zonder FK | FK toevoegen in Sprint 2 (Events) |
| 9 | Org-aanmaak geeft `pending` en vraagt platformactivatie | Onboarding vraagt een manuele stap | Bewust (KYC/fraude); later koppelen aan onboarding-flow |
| 10 | Larastan, SHA-pinning van Actions, `intl`/`bcmath` (uit Sprint 0) | Ongewijzigd | Blijven open |
