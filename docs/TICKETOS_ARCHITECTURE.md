# TicketOS --- Technische Architectuur

**Architectuurstatus:** Baseline voor implementatie\
**Architectuurstijl:** Modular monolith, API-first, multi-tenant\
**Regio:** Europese hosting als uitgangspunt

## 1. Architectuurdoelen

-   Commercieel SaaS-platform voor 10--100 organisatoren bij de eerste
    schaalfase.
-   Eén betrouwbare ticketvoorraad over alle kanalen.
-   Strikte tenant-isolatie.
-   Financiële traceerbaarheid en correcte PSP-integratie.
-   Mobiele toegangscontrole met beperkte offline noodmodus.
-   Onafhankelijke producten en deployments voor TicketOS, EventOS en
    horecaPOS.
-   Opschaalbaar zonder vroegtijdige microservices.

## 2. Gekozen technologie

  Laag                    Technologie
  ----------------------- ---------------------------------------------------
  Backend                 PHP 8.4 + Laravel
  Database                MariaDB, InnoDB
  Webfrontend             Vue 3 + TypeScript
  UI                      Tailwind CSS
  Mobiele app             Flutter (iOS/Android)
  Lokale mobiele opslag   SQLite, versleuteld waar ondersteund
  Cache / queue           Redis + Laravel Queues
  Realtime                Laravel Reverb / WebSockets
  Webserver               Nginx
  Containers              Docker / Docker Compose
  Object storage          S3-compatible EU storage
  API                     REST, versioned `/api/v1`
  CI/CD                   GitHub Actions
  Monitoring              Centrale logs, metrics, health checks en alerting

Versies worden in lockfiles en container images vastgezet. Geen floating
production tags.

## 3. Systeemcontext

``` mermaid
flowchart TB
  Visitor[Bezoeker] --> Store[TicketOS Storefront]
  Staff[Scanner / Medewerker] --> Mobile[TicketOS Flutter App]
  Org[Organisator] --> Portal[Organisatorportaal]
  Admin[Platformbeheer] --> AdminUI[Platform Console]
  Partner[Externe partners / POS] --> API[TicketOS API]
  Store --> API
  Portal --> API
  AdminUI --> API
  Mobile --> API
  API --> App[Laravel Modular Monolith]
  App --> DB[(MariaDB)]
  App --> Redis[(Redis)]
  App --> S3[(Object Storage)]
  App --> PSP[Payment Service Provider]
  App <--> EventOS[EventOS API]
  App <--> POS[HorecaPOS API]
```

## 4. Backendstructuur

Laravel modular monolith met domeingrenzen. Modules delen één deployment
en database, maar communiceren via expliciete application
services/events; controllers bevatten geen businesslogica.

Domeinen: - Identity & Access - Organizations & Tenancy - Events &
Venues - Ticketing & Ticket Types - Inventory & Reservations - Orders &
Checkout - Payments & PSP - Finance & Ledger - Access Control &
Scanning - Customers & Consent - Marketing & Promotions - Invoicing &
Tax - Integrations & Webhooks - Platform & Subscriptions - Audit &
Support

Aanbevolen structuur:

``` text
app/
  Domain/
    Identity/
    Organizations/
    Events/
    Ticketing/
    Inventory/
    Orders/
    Payments/
    Finance/
    Access/
    Customers/
    Marketing/
    Invoicing/
    Integrations/
    Platform/
    Audit/
  Application/
  Infrastructure/
  Http/
    Controllers/Api/V1/
    Middleware/
    Requests/
    Resources/
  Jobs/
  Events/
  Policies/
  Support/
```

Domeinlogica hoort in services/use-cases en domain objects, niet in
controllers of Vue-components.

## 5. Multi-tenancy

Start met shared database/shared schema en `organization_id` op alle
organisatorgebonden records. Publieke marktplaatsdata wordt alleen via
expliciete publicatievelden zichtbaar.

Verplichte maatregelen: - TenantContext wordt afgeleid van
geauthenticeerde membership of gevalideerde API-credential. - Middleware
initialiseert tenantcontext. - Policies controleren tenant- en
eventrechten. - Query scopes zijn defense-in-depth, nooit de enige
beveiligingslaag. - Mutaties valideren tenant ownership opnieuw. - Jobs
en events dragen expliciete tenantcontext. - Webhooks worden aan de
juiste organisatie/provider-account gekoppeld. - Cache keys,
object-storage paths en exports zijn tenant-aware. - Cross-tenant
negatieve tests voor elke belangrijke resource.

Een `organization_id` die de client meestuurt, is nooit op zichzelf
bewijs van toegang.

## 6. Ticketvoorraad en orderconsistentie

Inventory is een kritieke transactionele grens. Alle kanalen roepen
dezelfde Inventory/Reservation use-cases aan.

Aanbevolen flow: 1. Start DB-transactie. 2. Lock relevante inventory
row(s) met `SELECT ... FOR UPDATE`. 3. Controleer verkoopvenster,
limieten en beschikbare hoeveelheid. 4. Maak reservation met expiry. 5.
Verhoog reserved quantity of registreer reserveringsregels atomair. 6.
Commit. 7. Betaling gebeurt buiten de DB-transactie. 8. Webhook of
geverifieerde PSP-status bevestigt betaling. 9. In transactie:
controleer idempotency, markeer order betaald, consumeer reservatie,
geef tickets uit. 10. Expiry job geeft verlopen reservaties vrij.

Databaseconstraints en unieke idempotency keys zijn verplicht. Geen
voorraad reserveren via read-then-write zonder lock of atomische
conditional update. Lange PSP-calls mogen nooit binnen een DB-transactie
lopen.

## 7. Betalingsarchitectuur

Provider abstraction met interface voor: - create payment; - retrieve
payment; - refund; - verify webhook; - payout/settlement informatie waar
provider dit ondersteunt.

Mollie is kandidaat voor eerste Belgische PSP-integratie, maar
providerselectie is nog een formele go/no-go. Ondersteun twee
contractuele modellen: - TicketOS/marketplace-achtige flow via
PSP-platformfunctionaliteit en correcte onboarding/split settlement; -
organisator ontvangt rechtstreeks via eigen PSP-account.

TicketOS mag klantengelden niet zelf ontvangen, vasthouden of
doorstorten zonder passende juridische en PSP-structuur. Gebruik waar
nodig een PSP-platformproduct met KYC/connected accounts.

Webhookregels: - signature/authenticity verifiëren; - provider event ID
uniek opslaan; - payload veilig bewaren volgens bewaarbeleid; -
idempotent verwerken; - status bij twijfel server-side bij provider
ophalen; - retries en dead-letter queue; - nooit vertrouwen op browser
redirect.

## 8. Financiële ledger

Double-entry ledger als interne financiële bron van waarheid: - elke
journal entry balanceert per currency; - entries en lines zijn
append-only; - correcties via reversal entries; - bedragen in minor
units; - elke posting verwijst naar bronobject en idempotency key; -
reconciliatie met PSP en payout batches; - geen financiële totalen
uitsluitend afleiden uit mutable ordervelden.

Ledger wordt pas gepost na gevalideerde business events. Scheid
klantbetalingen, platformomzet, commissies, service fees,
btw-verplichtingen, refunds en organisator-payables.

## 9. QR- en toegangscontrolearchitectuur

QR bevat een onvoorspelbare ticketidentifier en/of ondertekende token,
geen naam, e-mail of andere PII. Server controleert: - event en ticket
bestaan; - ticketstatus active is; - tijdsvenster geldig is; - juiste
zone/entitlement; - ticket niet eerder ingecheckt is; - tokenversie niet
ingetrokken is.

Online scan wordt atomair verwerkt zodat twee gelijktijdige scans
slechts één geldige check-in kunnen opleveren.

Offline noodmodus: - eventmanifest en beperkte ticketdataset vooraf
synchroniseren; - manifest ondertekenen en expiratie toepassen; - lokale
SQLite opslag; - toestelidentiteit en scannerrechten; - lokale
duplicate-detection; - lokale scanqueue met unieke event- en
device-ID; - na herstel sync via idempotente endpoint; - server markeert
conflicten en dubbele offline claims.

Offline modus is best-effort noodvoorziening, niet equivalent aan
centrale online validatie.

## 10. API- en integratiearchitectuur

-   Prefix `/api/v1`.
-   JSON request/response.
-   OAuth2/OIDC of first-party tokenstrategie voor gebruikers; scoped
    API credentials voor serverpartners.
-   Rate limits per gebruiker, organisatie en credential.
-   Idempotency key voor order-, payment-, refund- en mutatie-endpoints.
-   Webhooks met signing secret, timestamp en retrybeleid.
-   OpenAPI 3.x als contractbron.
-   Breaking changes via nieuwe API-major version.
-   Correlation ID op elk request en doorheen jobs.

## 11. Frontendarchitectuur

Vue 3 + TypeScript: - `storefront`: publieke marktplaats en
organisatorwebshops; - `organizer`: organisatorportaal; - `platform`:
superadmin console; - `shared`: design system, API client, auth, i18n.

Scheiding per app via routes/layouts en permissions. Frontend is nooit
autoritatief voor prijzen, rechten, voorraad of betaalstatus.

## 12. Mobiele architectuur

Flutter-app met feature modules: - authentication; - visitor; -
tickets; - scanner; - event operations; - organizer overview; - local
database; - sync engine; - device registration.

Scanner: - camera scanning; - online validation; - offline manifest; -
encrypted local persistence; - append-only scan queue; - background
sync; - conflict UI.

App ondersteunt rollen via capability-driven navigation; geen aparte
app-binaries per rol vereist in de eerste fase.

## 13. Infrastructuur en deployment

Productiecomponenten: - Nginx reverse proxy; - Laravel app containers; -
queue worker containers; - scheduler; - MariaDB op aparte
databasehost/container met persistent volume; - Redis; - object
storage; - monitoring/logging; - backup target buiten de primaire host.

Indicatieve startcapaciteit voor groeifase: - app node: 8 vCPU / 16 GB
RAM; - database node: 4--8 vCPU / 16 GB RAM, snelle SSD/NVMe; - worker
node: 2--4 vCPU / 8 GB RAM; - EU-regio, private networking, firewall en
TLS.

Dit zijn startwaarden, geen gegarandeerde capaciteit. Definitieve sizing
gebeurt met loadtests, workloadprofielen en databasebenchmarks.
Single-region/single-primary is eenvoudiger, maar vereist
gedocumenteerde recovery en aanvaarde beschikbaarheidsrisico's.

## 14. Security baseline

-   HTTPS overal; HSTS op publieke domeinen.
-   MFA verplicht voor platformbeheer en aanbevolen/verplicht voor
    organisatoradmins.
-   Password hashing met Laravel defaults/Argon2id waar passend.
-   Secrets in secret manager/environment injection; nooit in Git.
-   Least privilege voor DB, storage, PSP en API tokens.
-   CSRF-bescherming waar cookie-auth gebruikt wordt.
-   Rate limiting en abuse controls.
-   Input validation en output encoding.
-   Upload scanning, MIME validation en beperkte bestandstypes.
-   Auditlogs voor financiële, toegangs- en beheeracties.
-   Encryptie at rest voor backups en gevoelige opslag.
-   Dependency scanning, SAST en container scanning in CI.
-   Penetratietest vóór commerciële lancering.

## 15. Observability en continuïteit

Metrics: - API latency/error rate; - queue depth/failed jobs; - payment
success/failure; - reservation expiry; - ticket issuance; - scan
throughput/duplicate attempts; - DB connections/locks/slow queries; -
webhook delay and retries.

Backups: - dagelijkse full backup en frequente binlogs/PITR waar
ondersteund; - versleutelde offsite kopie; - periodieke restoretest; -
gedocumenteerde RPO/RTO, formeel te bepalen.

## 16. Repository-indeling

``` text
ticketos/
  apps/
    storefront/
    organizer/
    platform/
    mobile/
  backend/
  docs/
    TICKETOS_PRD.md
    TICKETOS_ARCHITECTURE.md
    TICKETOS_DATABASE.md
    TICKETOS_API.md
  infra/
    docker/
    nginx/
    monitoring/
    deployment/
  tests/
  scripts/
  .github/workflows/
  CLAUDE.md
  README.md
  docker-compose.yml
```

## 17. Architectuurbeslissingen die expliciet open blijven

-   Definitieve PSP/provider en marketplace payout-constructie.
-   Hostingprovider, exacte managed services en SLA.
-   Exacte Laravel/Vue/Flutter versies bij projectstart.
-   OIDC-provider versus first-party auth implementation.
-   E-mail/SMS provider.
-   Definitieve offline manifest cryptografie en threat model.
-   Boekhoudexportformaten en fiscale implementatie per land.

Deze keuzes worden via ADR's vastgelegd; Claude Code mag ze niet
stilzwijgend wijzigen.
