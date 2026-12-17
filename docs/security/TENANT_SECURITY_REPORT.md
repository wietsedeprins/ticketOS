# Tenantbeveiligingsrapport — Sprint 1, 2 en 3

- **Datum:** 2026-12-14
- **Scope:** identity, organisaties, memberships, uitnodigingen, rollen,
  API-credentials, exports, auditlogs en platform-supportmodus
  (Sprint 1).
- **Basis:** CLAUDE.md §5 ("een ontbrekende tenantcheck is een
  release-blocker"), ADR-0002 (shared schema + `organization_id`),
  ADR-0004 (Sanctum) en ADR-0011 (Sprint 1-uitwerking).
- **Conclusie:** voor alle Sprint 1-resources is tenantisolatie
  server-side afgedwongen en met negatieve tests aangetoond. Er staan
  **geen open release-blockers** op tenantisolatie. Restrisico's en
  niet-uitgevoerde tests staan in §6 en §7.

## 1. Hoe tenantcontext ontstaat

Tenantcontext (`App\Domain\Tenancy\TenantContext`, request-scoped) wordt
**uitsluitend** gezet door de middleware `ResolveTenantContext`, op één
van drie manieren:

| Bron | Voorwaarden (allemaal server-side) |
|---|---|
| **Membership** | Ingelogde gebruiker (actief), membership `active` in precies die organisatie, organisatiestatus `pending` of `active`, MFA aanwezig als de organisatie dat eist. |
| **API-credential** | Geldige key (`X-API-Key`), hash-match in constante tijd, niet ingetrokken of verlopen, organisatie actief, **en** de route declareert een `scope:`-middleware die de key bezit (default deny). |
| **Supportsessie** | Platformoperator met MFA, header `X-Support-Session` met een **eigen**, actieve, niet-verlopen sessie voor **deze** organisatie, en de platformpermission voor het sessieniveau die nog steeds geldt. |

Wat **nooit** tenantcontext bepaalt: `organization_id` in body of query,
headers zoals `X-Organization-Id` of `X-Tenant-Id`, of een organisatie-ID
in de URL zonder geldige membership. Het `{organization}`-segment in de
URL wordt alleen opgezocht **binnen** de memberships van de gebruiker.
Een andere tenant krijgt `404`, niet `403`, zodat het bestaan van een
organisatie niet uitlekt.

## 2. Verdedigingslagen

1. **Middleware-volgorde.** `ResolveTenantContext` staat in de
   prioriteitslijst vóór `SubstituteBindings`. Geneste route-modellen
   (`{membership}`, `{invitation}`, `{role}`, `{credential}`, `{export}`)
   worden daardoor al met actieve tenantscope geresolved. Een ID van
   tenant B in een URL van tenant A geeft `404`.
2. **Global scope `BelongsToOrganization`.** De tenantgebonden modellen
   `Membership`, `Invitation`, `ApiCredential` en `DataExport` filteren
   automatisch op de actieve organisatie. Bij `create` weigert de scope
   records voor een andere organisatie (`LogicException`). Rollen worden
   via de expliciete scope `Role::assignableIn($org)` opgezocht
   (sjablonen plus eigen rollen van die organisatie, ook in route
   binding). `SupportSession` is een platformrecord. Het wordt altijd
   gefilterd op `operator_user_id` van de ingelogde operator, met een
   expliciete check op `organization_id`.
3. **Policies.** Elke actie controleert eigenaarschap
   (`organization_id === context`) én de vereiste permission
   (`TenantPolicy::ownsAndAllows`). FormRequests autoriseren nu **vóór**
   validatie, zodat onbevoegden niets over de payloadregels leren.
4. **Least privilege.** Zie `ROLE_PERMISSION_MATRIX.md`: subset-regel
   bij rollen en leden, staff-only-filter voor partners en verkopers, en
   bescherming van de laatste owner onder row lock.
5. **Resetten per request.** De globale middleware `ResetTenantContext`
   wist de context bij begin en einde van elke request (ook voor Octane
   en lange runtimes). Controllers krijgen de context niet via de
   constructor, omdat die gecachet wordt.
6. **Queue-jobs** dragen expliciet `organization_id` mee en filteren
   zelf, met `withoutGlobalScope('tenant')` plus een expliciete
   `where('organization_id', …)`. De globale scope is in een worker niet
   actief. Ook `Context::add('organization_id')` voor de logs.
7. **Storage-paden** zijn tenantgebonden:
   `tenants/{org_public_id}/exports/{export_public_id}.csv`.
8. **Audit.** Alle gevoelige acties worden met `organization_id`,
   actor, eventueel `support_session_id` / `actor_credential_id` en
   correlation ID gelogd. Organisaties zien via `/audit-logs` alleen hun
   eigen records. `audit_logs` is append-only (model-guard en
   MariaDB-triggers).

## 3. Bewust cross-tenant endpoints

| Endpoint | Waarom veilig |
|---|---|
| `POST /invitations/accept` | Token (64 random tekens, opgeslagen als SHA-256) **en** geverifieerd e-mailadres dat overeenkomt met het uitgenodigde adres. Elke mismatch geeft één generieke `404 invitation_invalid`. Accept loopt onder row lock en is idempotent. |
| `GET /organizations`, `GET /me` | Tonen alleen de eigen memberships van de gebruiker. |
| `/platform/*` | Platformpermission **en** MFA bij elke request. Geeft geen toegang tot tenantdata behalve de organisatielijst en de auditlog met filter. Inhoudelijke toegang alleen via een geauditeerde supportsessie. |

## 4. Supportmodus

- Verplichte reden (≥ 15 tekens), niveau `read_only` of `read_write`
  (dat laatste vereist `platform.support.write`) en duur van maximaal 120
  minuten. De sessie is gebonden aan operator **en** organisatie.
- **Elke** request in support (ook reads, ook geweigerde) wordt
  geauditeerd als `support.request`, met methode, route en status.
  Wijzigingen dragen `support_session_id` en `actor_type =
  platform_operator`.
- Verlopen sessies geven `403 support_session_expired`. Ze worden lazy
  gesloten (bij gebruik) en elke minuut via `ticketos:support-expire`,
  met audit `support_session.expired`.
- De UI-indicator gebruikt de responseheaders
  `X-TicketOS-Support-Session` / `X-TicketOS-Support-Expires-At` en de
  `SupportModeBanner` in de platformconsole: altijd zichtbaar, met
  organisatie, niveau, resterende tijd, reden en een stopknop.
- Wie zijn platformrol verliest, verliest onmiddellijk de supporttoegang
  (getest).

## 5. Uitgevoerde tests (bewijs)

Uitgevoerd in Docker (`docker compose exec -T app php artisan test`) op
MariaDB 13.1. Volledige suite: **186 tests, 0 failures, 0 skipped**
(zie `docs/sprints/SPRINT_1_REPORT.md` §5 voor exacte commando's).

| Suite | Tests | Wat ze aantonen |
|---|---:|---|
| `Tenancy/CrossTenantIsolationTest` | 42 | Owner A krijgt `404` op **elk** van de 24 tenant-endpoints van B (lezen, wijzigen, verwijderen, export, download, audit, API-keys, rollen, uitnodigingen, security, close). B blijft ongewijzigd. Child-ID's van B in een URL van A geven `404`. `organization_id` in body, query en headers (`X-Organization-Id`, `X-Tenant-Id`) wordt genegeerd. Rol-ID's van B kunnen niet in A worden toegekend. Lijsten, auditlog en export-CSV bevatten alleen eigen data. API-key van A kan niet bij B. Geschorste en verwijderde leden verliezen toegang. Een partner van A heeft geen toegang tot B. Context lekt niet tussen requests. |
| `Organizations/RoleBoundariesTest` | 17 | Matrix van 9 rollen × 11 acties via de API. Een admin kan geen owner maken en geen owner schorsen. Partners en verkopers krijgen geen staff-only-rollen. Staff-only-permissions blijven onwerkzaam, ook via een gemengde rol in de DB. Eigen rollen alleen met eigen permissions. Sjablonen zijn read-only. Een rol in gebruik is niet verwijderbaar. Laatste owner en eigen lidmaatschap zijn beschermd. Revoke is definitief. API-keys bereiken geen beheerroutes. |
| `Organizations/InvitationTest` | 9 | Token alleen als hash. Mail bevat alleen het token. Audit bevat alleen een e-mailhash. Uitnodiging is gebonden aan het adres. Ongeverifieerd adres wordt geweigerd. Verlopen, ingetrokken en onbekende tokens geven dezelfde generieke `404`. Accept is idempotent. Dubbele uitnodigingen geven `409`. Heruitnodigen gebeurt zonder oude rollen. Gesloten organisatie wordt geweigerd. |
| `ApiCredentials/ApiCredentialTest` | 10 | Key één keer zichtbaar, alleen de hash opgeslagen, nooit in lijsten of audit. Scope-enforcement en default deny. Ingetrokken, verlopen, gemanipuleerde en misvormde keys geven `401`. Rotatie zonder grace (oude key meteen ongeldig) en met grace. Geschorste organisatie geeft `401`. Rate limit per credential. Alleen gemachtigden beheren keys. |
| `Platform/SupportModeTest` | 10 | Permission, MFA en reden zijn verplicht. Duur wordt begrensd. `read_only` versus `read_write`. Elke request wordt geauditeerd, met headers. Sessie gebonden aan operator en organisatie. Expiry geeft `403` plus audit. Het expire-commando werkt. Beëindigen is idempotent. Rolverlies blokkeert meteen. De organisatie ziet de supportactiviteit in haar eigen auditlog, en B niets. |
| `Organizations/OrganizationLifecycleTest` | 8 | Aanmaken alleen met geverifieerd adres. Wijzigingen geauditeerd, slug niet wijzigbaar. `require_mfa` wordt afgedwongen. Sluiten met slugbevestiging. Admin kan niet sluiten. Platformschorsing blokkeert leden. |
| `Organizations/MemberExportTest` | 3 | CSV-formule-injectie geblokkeerd (gevonden en gefixt in deze sprint). Job idempotent bij retry. Tenantpad. Downloadrecht en expiry. |
| `Audit/SensitiveActionsAuditTest` | 3 | Gevoelige acties geauditeerd zonder wachtwoorden, tokens, key-secrets of uitgenodigde adressen. Append-only. Platformaudit vereist permission en filtert per organisatie, zonder IP of user agent in de output. |
| `Auth/AuthenticationTest`, `Auth/MfaTest` | 16 + 4 | Sessies alleen voor de SPA. Identieke fout voor onbekend adres en verkeerd wachtwoord. Rate limiting. MFA en TOTP-replaybescherming (bug gevonden en gefixt). Recovery codes eenmalig. Geblokkeerde gebruiker verliest toegang. Rotatie van refresh tokens met detectie van hergebruik. |
| Frontend `apps/platform`, `apps/organizer`, `packages/shared` | 37 | CSRF-handshake. Supportheader alleen op supportrequests. Banner altijd zichtbaar met verval. Key één keer getoond en daarna vergeten. Auth-guard en open-redirectbescherming. |

End-to-end rooktest via de echte stack (Vite-proxy → Nginx → PHP-FPM →
MariaDB): CSRF-cookie `204`, login `200`, `/me` toont alleen
`Demo Festival A`, members van `Demo Club B` als owner A `404`, mutatie
zonder CSRF-header `419`.

## 6. Bevindingen tijdens deze sprint (gefixt)

| # | Bevinding | Impact | Fix |
|---|---|---|---|
| 1 | TOTP-replay mogelijk: google2fa geeft `true` (geen stap) terug als er nog geen vorige stap is, waardoor de eerste code niet als gebruikt werd opgeslagen. | Code kon binnen het venster opnieuw gebruikt worden. | Altijd een integer als vorige stap meegeven, alleen `int`-resultaten accepteren. Test `MfaTest`. |
| 2 | Validatie liep vóór autorisatie in tenant-FormRequests. | Onbevoegden kregen `422` met veldinfo in plaats van `403`. | `authorize()` in de FormRequests, met een tweede check in de controller. |
| 3 | `rotate` zonder body gaf `500` (precedentie van `?? 0` na een cast). | Beschikbaarheid. | Expliciete parsing. Test `ApiCredentialTest`. |
| 4 | E-mailkolom in de export-CSV niet beschermd tegen formule-injectie. | Code-uitvoering in spreadsheets van de organisator. | `safeCell` op het e-mailadres. Test `MemberExportTest`. |
| 5 | Verouderde tenantcontext in gecachte controllers (gevonden in eerdere ontwikkelstap). | Mogelijk verkeerde tenant in lange runtimes. | Geen constructor-injectie meer, plus de globale `ResetTenantContext`. |

## 7. Restrisico's en niet-uitgevoerde tests

- **Echte parallelle concurrency NOT RUN.** Laatste-owner-bescherming,
  uitnodiging-accept, refresh-rotatie en TOTP-stap gebruiken row locks of
  cache-locks. Getest is idempotentie bij **sequentiële** herhaling, niet
  met parallelle connecties. Aanbevolen vóór GA: een parallelle test
  (bijv. `pcntl_fork` of meerdere HTTP-clients) op de stack.
- **Rate limits** gebruiken Redis. In tests de array-store; het
  login-limiet is getest, het per-credential-limiet ook.
- **Downloadrecht op exports** geldt per permission (`data.export`), niet
  per aanvrager: alle gemachtigden van dezelfde organisatie kunnen
  elkaars exports downloaden. Dit is bewust zo (finance-teams); herzien
  als exports in latere sprints persoonsgevoeliger worden.
- **Auditlog bewaart IP en user agent** (DB-doc §13). De API toont ze
  niet. De bewaartermijn volgt met het GDPR-werk (latere sprint).
- **Key-omgevingsmarker:** de code-default van `TICKETOS_API_KEY_ENVIRONMENT`
  is `live`; `backend/.env.example` zet lokaal `test`. Elke niet-productie-
  deployment moet `test` zetten, zodat gelekte keys herkenbaar zijn.
- **SSO** bewust buiten scope (ADR-0004).
- **WebAuthn/passkeys** buiten scope; MFA is TOTP met recovery codes
  (ADR-0011).
- **Penetratietest of externe review:** NOT RUN.

## 8. Sprint 2-aanvulling: catalogus, voorraad en reservaties

- **Datum:** 2026-12-16
- **Scope:** venues, events, access zones, ticket types, prijsregels,
  verkoopkanalen, promoties, voorraad en reservaties (ADR-0012).
- **Conclusie:** alle nieuwe resources zijn tenantgebonden en met
  negatieve tests afgedekt. Er staan geen open release-blockers op
  tenantisolatie.

### Maatregelen

- Elke nieuwe tabel heeft `organization_id` met een foreign key, en het
  model gebruikt de global scope `BelongsToOrganization`.
- De API werkt uitsluitend met `public_id` (ULID). Interne ids komen
  nooit in responses.
- Routes staan genest onder `organizations/{organization}`. Geneste
  objecten gebruiken scoped bindings: een ticket type van een ander
  event resolvet niet (404).
- Elke policy controleert eigendom (`owns`) én permission. Bij
  event-gebonden rollen gebeurt dat per event (`allowsForEvent`).
- Ids die in een body worden meegegeven (`venue_id`, `event_id`,
  `ticket_type_ids`, `access_zone_ids`, `sales_channel_ids`) worden
  opgezocht binnen de tenant. Een id van een andere tenant geeft een
  veldspecifieke 422 "onbekend", geen 403, zodat het bestaan ervan niet
  lekt.
- Idempotency keys zijn uniek per organisatie: dezelfde sleutel bij
  tenant B raakt nooit de reservatie van tenant A.
- Een verkoper (lid of API-key) ziet en beheert alleen de eigen
  reservaties. Supportsessies kunnen niet reserveren.
- Reservaties bewaren geen persoonsgegevens: alleen actor-type, user-id
  of credential-id.
- Een verborgen ticket type zonder geldige toegangscode geeft dezelfde
  fout als een onbekend type.
- Presale-codes staan alleen als SHA-256-hash in de database. De API
  toont alleen `has_access_code`.

### Bewijs (uitgevoerde tests)

- `CatalogTenantIsolationTest`: 4 tests.
  - Een owner en een API-key van B krijgen 404 op elke resource van A,
    in elke lees- en schrijfmethode.
  - Lijsten van B bevatten niets van A.
  - Ids van A in bodies van B zijn "onbekend".
- `ReservationApiTest::test_tenant_isolation_for_reservations` en
  `test_seller_cannot_see_reservations_of_others`.
- `ParallelReservationTest` (groep `concurrency`): echte parallelle
  processen. Zie `docs/sprints/SPRINT_2_REPORT.md`.

### Restrisico's

- Er is nog geen API om event-gebonden rollen toe te kennen. De
  resolutie zelf is getest via de database.
- Een penetratietest of externe review: NOT RUN.

## 9. Sprint 3-aanvulling: storefront, orders, betalingen en tickets

- **Datum:** 2026-12-17
- **Scope:** publieke storefront, checkout, klanten, consent, orders,
  betalingen, betaalaccounts, webhooks, refunds, tickets, QR-tokens,
  branding en eigen domeinen (ADR-0013).
- **Conclusie:** alle nieuwe tenantgebonden resources zijn met
  negatieve tests afgedekt. Er staan geen open release-blockers op
  tenantisolatie.

### Maatregelen

- **Storefront zonder tenantcontext.** De organisatie komt uit de slug
  of een geverifieerd domein, nooit uit een `organization_id` van de
  client. Event- en ticket-type-ids worden alleen binnen die
  organisatie opgezocht; een id van een andere organisatie geeft 404.
- **Koper-toegang.** Een order is alleen leesbaar met het eigen
  `X-Order-Token` (HMAC, hash in de database). Een fout of ontbrekend
  token geeft 404, ook voor een bestaande order. De pdf vereist een
  geldige signed URL.
- **Organisatorroutes** staan genest onder `organizations/{organization}`
  met policies (`owns` + permission). Orders, refunds en domeinen van
  een andere tenant geven 404.
- **Jobs en webhooks** hebben geen tenantcontext. Ze laden objecten
  expliciet via de betaling of order, zonder global scope, en schrijven
  alleen naar die order. Logs bevatten `organization_id` en public ids,
  geen e-mailadressen of tokens.
- **Betaalaccounts.** Een organisatie kan alleen het platformaccount of
  een eigen account gebruiken. Een account van een andere organisatie
  is onbereikbaar, ook via instellingen. Webhooksecrets zijn
  versleuteld en verschijnen nooit in een response.
- **Webhooks** worden per account geverifieerd. Een vervalst event kan
  het echte niet blokkeren (geen `provider_event_id` bij een ongeldige
  signature).
- **Klanten** zijn per organisator: hetzelfde e-mailadres bij een
  andere organisator is een andere klant. Marketing-opt-in geldt alleen
  voor die organisator.
- **Eigen domeinen** zijn globaal uniek; `domain_taken` verraadt niet
  bij wie. Alleen geverifieerde domeinen van actieve organisaties
  resolven.
- **QR-tokens** bevatten geen persoonsgegevens en staan alleen als hash
  in de database.
- **Idempotency keys** voor orders en refunds zijn uniek per organisatie.

### Bewijs (uitgevoerde tests)

- `CommerceTenantIsolationTest` (15 tests): ids van B in URL's van A
  (orders, refunds, domeinen, branding) geven 404; lijsten bevatten
  alleen eigen data; een API-key van A leest geen orders van B; een
  betaalroute kan geen account van een andere tenant kiezen; een order
  zonder eigen token is onzichtbaar; de pdf vraagt een geldige
  signature; domeinen zijn uniek zonder eigenaar te lekken;
  betaalaccounts tonen nooit secrets.
- `RefundAndCancelTest::test_permissions_for_refund_and_cancel` en
  `test_api_key_can_read_but_not_refund`.
- `ParallelPaymentTest` (groep `concurrency`): echte parallelle
  processen, geen dubbele uitgifte of over-refund.

### Restrisico's

- Rate limiting op de storefront is per IP. Gedistribueerd misbruik
  vraagt bijkomende bescherming (WAF/bot-detectie) bij livegang.
- De order-access-token-link in de mail is een bearer-link: wie de mail
  heeft, ziet de order. Dat is de gangbare praktijk; tokenrotatie bij
  transfer volgt in Sprint 4.
- Een penetratietest of externe review: NOT RUN.
