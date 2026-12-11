# CLAUDE.md --- TicketOS Development Instructions

Dit bestand bevat bindende ontwikkelregels voor Claude Code en andere
ontwikkelaars. Lees eerst alle relevante documenten in `docs/` voordat
je code wijzigt.

## 1. Projectdoel

TicketOS is een commercieel multi-tenant SaaS-ticketingplatform. Het
ondersteunt: - centrale TicketOS-marktplaats; - organisatorwebshops en
white-label domeinen; - externe API-verkoop; - ticketcatalogus,
voorraad, reservaties en orders; - betalingen, refunds, commissies en
ledger; - mobiele toegangscontrole met beperkte offline noodmodus; -
organisatorportaal en platformbeheer; - integraties met EventOS en
horecaPOS.

TicketOS is een zelfstandig product met eigen repository, database en
deployment. Maak geen directe databasekoppelingen met EventOS of
horecaPOS.

## 2. Verplichte documentatie

Lees vóór implementatie: - `docs/TICKETOS_PRD.md` -
`docs/TICKETOS_ARCHITECTURE.md` - `docs/TICKETOS_DATABASE.md` -
`docs/TICKETOS_API.md`

Bij conflict geldt: 1. expliciete, recent goedgekeurde productbeslissing
van de eigenaar; 2. PRD voor productgedrag; 3. Architecture voor
technische grenzen; 4. Database/API-documenten voor hun respectieve
contracten; 5. bestaande code, zolang die niet strijdig is met
bovenstaande.

Stel tegenstrijdigheden voor als ADR; wijzig geen fundamentele keuzes
stilzwijgend.

## 3. Technische baseline

-   Backend: PHP 8.4 + Laravel.
-   Database: MariaDB + InnoDB.
-   Web: Vue 3 + TypeScript + Tailwind CSS.
-   Mobile: Flutter voor iOS en Android.
-   Cache/queues: Redis + Laravel Queues.
-   Realtime: Laravel Reverb/WebSockets.
-   Webserver: Nginx.
-   Containers: Docker.
-   Storage: S3-compatible object storage.
-   API: REST `/api/v1`, JSON, OpenAPI.
-   CI/CD: GitHub Actions.

Gebruik de versies die in `composer.lock`,
`package-lock.json`/`pnpm-lock.yaml`, Flutter lockfiles en Dockerfiles
zijn vastgelegd. Upgrade dependencies alleen doelbewust en documenteer
impact.

## 4. Architectuurregels

-   Bouw een modular monolith; introduceer geen microservices zonder
    expliciete goedkeuring.
-   Houd domeinlogica buiten controllers.
-   Gebruik application services/use-cases voor businessflows.
-   Houd modules en domeinverantwoordelijkheden gescheiden.
-   Gebruik events/jobs voor asynchrone taken.
-   Gebruik interfaces/adapters voor PSP's en externe integraties.
-   Frontend is nooit de bron van waarheid voor prijs, voorraad,
    betaling, ticketstatus of permissies.
-   Alle verkoopkanalen gebruiken dezelfde Inventory/Reservation engine.
-   Geen directe SQL- of databasekoppeling tussen TicketOS, EventOS en
    horecaPOS.
-   API-contracten en webhook schema's zijn versioned.

## 5. Multi-tenancy en autorisatie --- KRITIEK

Elke organisatorgebonden query en mutatie moet tenant-safe zijn.

-   Tenantcontext komt uit geauthenticeerde membership of gevalideerde
    API credential.
-   Vertrouw nooit blind op `organization_id` uit request body,
    querystring of URL.
-   Controleer object ownership en permissions server-side.
-   Gebruik policies en expliciete authorization checks.
-   Jobs, exports, events, caches en storage paths dragen tenantcontext.
-   Voeg cross-tenant negatieve tests toe voor elke nieuwe resource.
-   Platformbeheer gebruikt afzonderlijke permissions en supportmodus.
-   Geen debug- of adminendpoint dat tenantisolatie omzeilt.

Een ontbrekende tenantcheck is een release-blocker.

## 6. Voorraad, orders en ticketuitgifte --- KRITIEK

-   Voorraadreserveringen moeten atomair zijn.
-   Gebruik DB-transacties, row locks of atomische conditional updates.
-   Geen read-then-write race conditions.
-   Houd PSP netwerkcalls buiten DB-transacties.
-   Gebruik idempotency keys voor reservation, order, payment, refund en
    webhookverwerking.
-   Verlopen reservaties worden via betrouwbare jobs vrijgegeven.
-   Ticketuitgifte gebeurt alleen na server-side bevestigde betaling of
    expliciete gratis orderflow.
-   Browserredirects zijn geen betalingsbewijs.
-   Ticketgeneratie moet idempotent zijn.
-   Statusovergangen verlopen via expliciete state machines/services.
-   Schrijf concurrency tests voor voorraad en dubbele ticketuitgifte.

## 7. Betalingen en financiële integriteit --- KRITIEK

-   Gebruik een PSP adapter; koppel businesslogica niet aan één
    provider.
-   Verifieer webhook authenticiteit en verwerk provider event IDs
    uniek.
-   Bij onduidelijke betaalstatus: haal status server-side bij PSP op.
-   Geen dubbele refunds, postings, tickets of payouts.
-   Geld altijd als integer minor units en currency code; nooit float.
-   Ledger is double-entry, append-only en balanceert per currency.
-   Correcties via reversal entries, niet via overschrijven of
    verwijderen.
-   Reconcileer PSP, payments, ledger en payouts.
-   Sla PSP secrets niet plaintext op.
-   Activeer geen model waarbij TicketOS klantengelden vasthoudt of
    doorstort zonder goedgekeurde juridische/PSP-structuur.

Financiële code vereist tests voor retries, duplicate webhooks,
out-of-order events, refunds en rounding.

## 8. QR en toegangscontrole

-   QR-payload bevat geen persoonsgegevens.
-   Gebruik cryptografisch sterke, onvoorspelbare tokens.
-   Bewaar bij voorkeur tokenhashes; toon plaintext alleen bij
    gecontroleerde uitgifte.
-   Transfer/revoke roteert of trekt de vorige tokenversie in.
-   Online check-in is atomair en voorkomt dubbele check-in.
-   Elke scan logt event, ticket, toestel, gebruiker, ingang, tijd en
    resultaat.
-   Scannerrechten zijn event- en zonegebonden.
-   Offline modus is een noodoplossing en geen globale realtime
    validatie.
-   Offline batches zijn idempotent; conflicten worden expliciet
    geregistreerd en getoond.

## 9. GDPR en persoonsgegevens

-   Organisator beheert in beginsel eigen klant- en ticketgegevens.
-   TicketOS is doorgaans verwerker voor eventticketing; TicketOS kan
    zelfstandig verantwoordelijke zijn voor eigen platform- en
    wettelijke verwerkingen.
-   Geen cross-tenant datatoegang.
-   Geen automatische TicketOS-marketinginschrijving vanuit een
    organisatororder.
-   Leg consent vast met purpose, bron, policyversie en tijdstip.
-   Minimaliseer persoonsgegevens in logs en API responses.
-   Ondersteun export, rectificatie, verwijdering/anonymisatie en
    bewaartermijnen.
-   Geen persoonsgegevens in QR-codes, analytics events of publieke
    URLs.
-   Persoonsgegevens nooit opnemen in testfixtures tenzij synthetisch.

## 10. Securityregels

-   Valideer alle input server-side.
-   Gebruik Laravel policies, validation requests en output resources.
-   Gebruik parameterized queries/ORM; geen onveilige SQL-concatenatie.
-   Bescherm tegen IDOR, SQL injection, XSS, CSRF en mass assignment.
-   Secrets uitsluitend via environment/secret manager.
-   Commit nooit `.env`, credentials, private keys, PSP secrets of
    production dumps.
-   MFA voor platformbeheer.
-   Rate limits op auth, checkout, ticket lookup, scanning en API.
-   Uploads: MIME/type/size validatie, random storage names en malware
    scanning waar beschikbaar.
-   Log security events zonder secrets of overbodige PII.
-   Gebruik least privilege voor database, queue, storage en API
    accounts.

## 11. Codekwaliteit

-   Schrijf leesbare, kleine en doelgerichte classes.
-   Gebruik duidelijke domeinnamen; vermijd generieke `Helper`-klassen.
-   PHP: strict types waar haalbaar, type hints en consistente
    formatting.
-   TypeScript: geen `any` tenzij gemotiveerd.
-   Flutter/Dart: feature-first structuur en expliciete
    repository/service boundaries.
-   Geen businessregels dupliceren tussen frontend en backend.
-   Geen verborgen side effects in model accessors.
-   Geen hardcoded bedragen, btw-percentages, fees, rollen of
    permissies.
-   Configuratie via expliciete settings/config services.
-   Voeg comments toe voor reden/constraints, niet voor evidente code.

## 12. Testing --- verplicht

Voor elke feature: - unit tests voor domeinregels; - feature/API tests
voor happy path en foutpaden; - authorization tests; - tenant-isolation
tests; - idempotency tests waar mutaties of retries bestaan; -
concurrency tests voor voorraad en check-in; - contracttests voor
webhooks en externe API's.

Minimaal kritieke regressietests: - organisator A kan data van
organisator B niet lezen of wijzigen; - gelijktijdige
laatste-ticket-aankopen veroorzaken geen overselling; - duplicate PSP
webhook geeft geen tweede ticketuitgifte; - browser redirect zonder
bevestigde PSP-status geeft geen ticket; - dubbele online scan
resulteert in maximaal één succesvolle check-in; - revoked/transferred
ticket wordt geweigerd; - offline batch retry maakt geen dubbele
scanrecords; - ledger debet = credit per journal entry en currency.

Voer relevante tests uit vóór afronding. Meld exact welke tests wel/niet
zijn uitgevoerd.

## 13. Database- en migratieregels

-   Schemawijzigingen uitsluitend via migrations.
-   Geen handmatige productiewijzigingen.
-   Foreign keys, unieke constraints en indexen toevoegen.
-   Alle tenantgebonden tabellen voorzien van tenantrelatie.
-   Gebruik snapshots voor historische orderregels en factuurgegevens.
-   Geldbedragen als integer minor units.
-   UTC timestamps; timezone afzonderlijk bewaren.
-   Audit- en ledgerrecords niet hard deleten.
-   Migraties backward-compatible waar mogelijk.
-   Seeders bevatten geen secrets of echte persoonsgegevens.

## 14. API- en webhookregels

-   API prefix `/api/v1`.
-   JSON en consistente foutstructuur.
-   OpenAPI contract bijwerken bij endpointwijzigingen.
-   Breaking changes alleen via nieuwe major versie.
-   Rate limits en scopes toepassen.
-   Idempotency keys voor kritieke mutaties.
-   Webhooks signed, timestamped, retryable en idempotent.
-   Geen interne stack traces of provider secrets in responses.
-   Gebruik correlation IDs in requests, logs en jobs.

## 15. Frontendregels

-   Vue 3 Composition API + TypeScript.
-   Gebruik gedeelde API client en typed DTO's.
-   UI verbergt functies op basis van permissions, maar backend blijft
    autoritatief.
-   Gebruik serverprijzen en serverberekende fees.
-   Toon duidelijke loading, error, empty en success states.
-   Storefront moet mobielvriendelijk en toegankelijk zijn.
-   Alle gebruikersgerichte tekst via i18n (NL/FR/EN).
-   Geen vertrouwelijke gegevens in localStorage als veilige server-side
    sessie mogelijk is.

## 16. Flutterregels

-   Eén app met rolgebaseerde functionaliteit.
-   Scheid UI, domeinlogica, API clients en lokale opslag.
-   Lokale database alleen voor noodzakelijke offline data.
-   Beveilig tokens en gevoelige data via platform secure storage.
-   Offline manifest heeft expiry en integriteitscontrole.
-   Scanqueue is duurzaam, uniek en retry-safe.
-   Toon offline status en eventuele scanconflicten duidelijk.
-   Geen claim dat offline scans globaal realtime uniek zijn.

## 17. Logging en observability

-   Structured logs met timestamp, severity, environment, correlation ID
    en tenant context waar veilig.
-   Geen wachtwoorden, tokens, volledige QR-tokens, betaalkaartdata of
    onnodige PII loggen.
-   Monitor API errors, latency, queue failures, webhook retries,
    payment failures, inventory contention en scanconflicts.
-   Voeg health endpoints toe zonder interne secrets bloot te geven.
-   Fouten moeten operationeel traceerbaar zijn.

## 18. Git en workflow

-   Werk in kleine, reviewbare commits.
-   Gebruik branches voor features/fixes.
-   Geen force push naar beschermde branches.
-   Commit lockfiles.
-   Geen gegenereerde secrets of lokale databasebestanden committen.
-   Voeg `.env.example` toe met uitsluitend voorbeeldwaarden.
-   Houd README en docs actueel.
-   Gebruik conventional commit-stijl indien repository dit volgt.

## 19. Claude Code werkwijze

Bij elke opdracht: 1. Inspecteer de bestaande repository en relevante
documenten. 2. Vat kort samen wat al bestaat en welke bestanden geraakt
worden. 3. Maak een concreet implementatieplan. 4. Controleer of de
wijziging architectuur- of databasecontracten raakt. 5. Implementeer in
kleine stappen. 6. Voeg tests toe. 7. Voer relevante tests, linting en
typechecks uit. 8. Controleer diff op secrets, tenantlekken en
ongewenste scope. 9. Werk documentatie en OpenAPI bij. 10. Rapporteer
gewijzigde bestanden, commands en testresultaten.

Vraag alleen om verduidelijking wanneer een ontbrekende keuze de
correcte implementatie blokkeert. Maak geen grote ongevraagde refactors.

## 20. Niet doen

-   Geen microservices introduceren zonder goedkeuring.
-   Geen directe DB-koppeling met EventOS of horecaPOS.
-   Geen PSP-webhook als niet-geauthenticeerde publieke businessactie
    behandelen.
-   Geen ticket uitgeven op basis van client-side betaalstatus.
-   Geen voorraadlogica in controllers of frontend implementeren.
-   Geen tenantfilter weglaten.
-   Geen ledgerrecords overschrijven of verwijderen.
-   Geen secrets of echte persoonsgegevens committen.
-   Geen technische of productbeslissingen stilzwijgend wijzigen.
-   Geen "TODO" gebruiken als vervanging voor kritieke
    beveiligingslogica.

## 21. Definition of Done

Een taak is pas klaar wanneer: - functionele criteria zijn
gerealiseerd; - tenant- en permissionchecks bestaan; - relevante tests
slagen; - migraties en API-documentatie bijgewerkt zijn; - logging en
foutafhandeling aanwezig zijn; - geen secrets of onnodige
persoonsgegevens worden opgeslagen; - relevante lint/type checks
slagen; - eventuele beperkingen en niet-uitgevoerde tests expliciet
gerapporteerd zijn.

## 22. Startinstructie voor Sprint 0

Begin niet met ticketverkoop, PSP-integratie of mobiele offline
validatie. Sprint 0 legt de veilige technische fundering: -
repositorystructuur; - Laravel/PHP 8.4 skeleton; - Vue 3 + TypeScript
skeleton; - Flutter skeleton; - Docker Compose voor lokale
ontwikkeling; - MariaDB en Redis; - CI pipeline; - health checks; -
environment configuration; - logging en correlation ID; - basis
auditstructuur; - migrations/test framework; - OpenAPI startdocument; -
documentatie en ADR-template.

Maak eerst een inspectie van de repository. Behoud bestaande werkende
code en configuratie. Voer geen destructieve reset uit.
