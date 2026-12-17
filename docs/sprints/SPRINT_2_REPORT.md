# Sprint 2 — Events, Ticket Types & Inventory Engine: rapport

- **Datum:** 2026-12-16
- **Branch:** `claude/zealous-cerf-2dbawz` (de sessie mag enkel naar deze
  branch pushen)
- **Scope:**
  - venues, events, tijdzones, lifecycle, vertalingen en toegangszones;
  - de ticketcatalogus met alle PRD-categorieën;
  - verkoopvensters, capaciteit, min/max per order, prijsregels,
    promoties en verkoopkanalen;
  - één centrale voorraad- en reservatie-engine met expiry, server-side
    prijzen en idempotency.
  - Buiten scope: orders, betalingen, tickets en scanning.
- **Architectuurbesluit:**
  [ADR-0012](../adr/0012-catalog-and-inventory-engine.md), status
  *Accepted* (aanvaard door de eigenaar op 2026-12-16, na de merge).
- **Opgeleverd bij deze sprint:**
  - [Lokale testhandleiding](SPRINT_2_LOCAL_TESTING.md);
  - de bijgewerkte
    [rol-/rechtenmatrix](../security/ROLE_PERMISSION_MATRIX.md);
  - het bijgewerkte
    [tenantbeveiligingsrapport](../security/TENANT_SECURITY_REPORT.md) (§8).

## 1. Uitgangssituatie en plan

**Startpunt:** Sprint 1 is gemerged (wietsedeprins/ticketOS#14), met
identity, organisaties, RBAC, tenantcontext, API-keys en supportmodus.
De permissioncatalogus bevatte al `events.*`, `tickets.sell`, `orders.*`
en `marketing.manage`. `membership_roles.event_id` was voorbereid voor
event-gebonden rollen.

**Plan,** met per laag tests:

1. schema met database-invarianten;
2. domeinservices (Events, Ticketing, Marketing, Inventory);
3. de reservatie-engine met lockvolgorde en idempotency;
4. de HTTP-laag (requests, policies, resources, OpenAPI);
5. tests: regels, tenantisolatie en echte parallelle concurrency;
6. een minimale organisator-UI;
7. documentatie.

**Risico's vooraf:**

- oververkoop onder contentie;
- deadlocks bij orders met meerdere items;
- dubbele vrijgave bij racende expiry;
- tijdzonefouten;
- prijsmanipulatie door de client.

Al deze risico's zijn met tests afgedekt (§5).

## 2. Opgeleverde features

### Events en locaties (module `Events`)

- **Venues:** adres, land, IANA-tijdzone, capaciteit en status.
- **Events:**
  - begin, einde en deuren-open in UTC, met de tijdzone van het event;
  - munt, optionele totale capaciteit, maximum tickets per order;
  - verkoopvenster en `publish_at` voor gepland publiceren;
  - zichtbaarheid en `terms_version`;
  - vertalingen NL/FR/EN (`event_localizations`).
- **Lifecycle (state machine):**
  - `draft → scheduled → published`;
  - `published ⇄ sales_paused`, `published ⇄ sold_out`;
  - eindstatussen `completed` en `cancelled`.
  - Publiceren vraagt minstens één ticket type.
  - Annuleren geeft alle actieve reservaties vrij.
  - `ticketos:events-publish-scheduled` publiceert geplande events, elke
    minuut via de scheduler.
- **Tijden:** een tijd zonder offset (zoals uit een `datetime-local`-veld)
  wordt gelezen in de tijdzone van het event; een expliciete offset wint.
- **Toegangszones** per event (code, naam, capaciteit, standaardzone).
  Ticket types koppelen aan één of meer zones.

### Ticketcatalogus (module `Ticketing`)

- **Categorieën** volgens PRD §4.3:
  - `standard`, `regular`, `early_bird`, `late_bird`;
  - `vip`, `backstage`, `premium`;
  - `group`, `combi`, `free_registration`;
  - `day`, `weekend`, `season`, `subscription`;
  - `presale`, `membership`.
- **Velden per ticket type:**
  - prijs in minor units (0 voor gratis registratie);
  - `admits` (personen per ticket, voor groep en combi);
  - `valid_from`/`valid_until` (dag- en seizoenstickets);
  - min/max per order en een eigen verkoopvenster;
  - `personalization_required` en `transfer_allowed`;
  - vertalingen.
- **Presale/membership:** zichtbaarheid `hidden` met een toegangscode.
  De database bewaart alleen een SHA-256-hash; de API toont enkel
  `has_access_code`.
- **Prijsregels:** prijs per periode met prioriteit, voor early bird,
  regular en late. De actieve regel met de hoogste prioriteit wint,
  anders geldt de basisprijs.
- **Verkoopkanalen:**
  - elke organisatie krijgt `marketplace`, `organizer_store`,
    `partner_api` en `box_office` (`pos`);
  - eigen kanalen zijn mogelijk;
  - een ticket type kan beperkt worden tot bepaalde kanalen.
- **Capaciteit:** verhogen kan altijd. Verlagen kan niet onder
  `reserved + sold` (`capacity_below_allocated`). De som van de ticket
  types mag de eventcapaciteit niet overschrijden.

### Promoties (module `Marketing`)

- **Kortingen:** een percentage in basispunten of een vast bedrag.
- **Afbakening:** per event en optioneel per ticket type, met een
  periode.
- **Gebruikslimiet:** atomair afgedwongen, met de constraint
  `usage_count <= usage_limit`. Vrijgave of expiry geeft het gebruik
  terug.

### Voorraad en reservaties (module `Inventory`)

- **Eén voorraad per ticket type** (`inventory`), gedeeld door alle
  kanalen. De database weigert oververkoop zelf:
  - `CHECK (reserved_quantity + sold_quantity <= total_quantity)`;
  - unsigned kolommen, dus geen negatieve voorraad.
- **Reserveren:**
  - Endpoint: `POST /organizations/{org}/reservations` met verplichte
    header `Idempotency-Key`.
  - De transactie loopt met deze lockvolgorde: event (share lock),
    inventory `FOR UPDATE` oplopend op id, promotie `FOR UPDATE`, dan
    conditionele updates.
  - Isolatie: READ COMMITTED (ADR-0012 §6).
  - Het verzoek slaagt helemaal of helemaal niet; er blijft nooit een
    gedeeltelijke hold achter.
- **Controles vóór de reservatie:**
  - eventstatus `published` en het verkoopvenster van event en type;
  - status en kanaal van het ticket type;
  - min/max per type en het maximum per order;
  - de toegangscode;
  - de promotie: geldigheid, scope en limiet;
  - het kanaal moet bij de actor passen (API-key → `partner_api`, lid
    met `tickets.sell` → `pos`).
- **Prijs:** de server berekent subtotaal, korting en totaal per regel,
  met een snapshot op `reservation_items`. Prijsvelden van de client
  worden genegeerd.
- **Idempotency:**
  - hetzelfde verzoek geeft dezelfde reservatie (`200`,
    `Idempotent-Replayed: true`);
  - een andere payload met dezelfde sleutel geeft
    `409 idempotency_key_conflict`;
  - bij gelijktijdige retries maakt precies één verzoek een reservatie.
- **Expiry:**
  - de TTL is 15 minuten (config);
  - `ticketos:reservations-expire` draait elke minuut via de scheduler,
    in batches;
  - bij lezen verloopt een te late reservatie meteen (lazy);
  - elke reservatie gaat precies één keer van `active` naar `released`,
    `expired` of `converted`.
- **Vrijgeven:** `DELETE` is idempotent. Een omgezette reservatie geeft
  `409 reservation_not_active`. `ReservationService::convert` bestaat
  voor Sprint 3 (orders) en is getest.
- **Beschikbaarheid:** `GET …/events/{event}/availability` geeft per
  ticket type `total/reserved/sold/available`, de actuele prijs en
  `on_sale`.

### Autorisatie en tenancy

- **Policies:** `VenuePolicy`, `EventPolicy` (met `allowsForEvent`
  voor event-gebonden rollen), `SalesChannelPolicy`, `PromotionPolicy`
  en `ReservationPolicy`.
- **Eigen reservaties:** een verkoper ziet alleen de eigen reservaties;
  `orders.view`/`orders.manage` geeft toegang tot alle reservaties.
- **API-scopes:**
  - `events:read`/`events:write` voor de catalogus;
  - `orders:create`/`orders:read` voor reservaties.
  - Promoties en het schrijven van kanalen werkt alleen voor ingelogde
    leden.
- **Rate limit:** reservaties zijn begrensd op 120 per minuut per actor
  (`TICKETOS_RATE_LIMIT_RESERVATIONS_PER_MINUTE`).
- **Support:** de supportsessie krijgt `events.view` (read_only) en
  `events.manage` (read_write). Reserveren mag support niet.

### Web (organisatorportaal)

- Een tabblad **Events** met de lijst (tijden in de tijdzone van het
  event) en een aanmaakformulier.
- Een eventpagina met:
  - lifecycle-knoppen;
  - ticket types met teller `totaal/gereserveerd/verkocht/beschikbaar`;
  - een formulier voor nieuwe ticket types.
- Prijzen worden zonder floats geparsed (`parseMoneyToMinor`).
- Alle teksten zijn vertaald (NL/FR/EN).
- De knoppen volgen de permissions; de backend blijft autoritatief.

### Demo-data

`DemoCatalogSeeder` maakt deze data, synthetisch en idempotent:

- **Organisatie A, *Demo Summer Festival*** (gepubliceerd):
  - venue *Demo Arena* met zones MAIN, VIP en BACKSTAGE;
  - ticket types:
    - `WEEKEND`, met prijsregels early bird en late;
    - `DAY1`, `VIP` en `GROUP4` (admits 4);
    - `PRESALE`: verborgen, code `DEMO-PRESALE`;
    - `KIDS`: gratis;
    - `LAST10`: capaciteit 10;
  - promotie `DEMO10` (10 %, limiet 100).
- **Organisatie A, *Demo Winter Club Night*:** draft.
- **Organisatie B, *Demo Club Night B*:** gepubliceerd.

## 3. Belangrijkste gewijzigde/nieuwe bestanden

- **Migraties:** `backend/database/migrations/2026_12_16_000100…000300`.
- **Domein:** `backend/app/Domain/{Events,Ticketing,Marketing,Inventory}/`
  met:
  - enums en modellen;
  - de services `EventService`, `EventLifecycle`, `VenueService`,
    `AccessZoneService`, `TicketTypeService`, `PriceRuleService`,
    `SalesChannelService`, `PriceCalculator`, `PromotionService`,
    `ReservationService`, `ReservationExpiry` en `AvailabilityService`.
- **Concurrency-helper:**
  `backend/app/Support/Database/RowLockingTransaction.php`.
- **Commands:** `ExpireReservationsCommand` en
  `PublishScheduledEventsCommand`, ingepland in `routes/console.php`.
- **HTTP:**
  - `backend/app/Http/Controllers/Api/V1/Catalog/*`;
  - `backend/app/Http/Requests/Catalog/*`;
  - `backend/app/Http/Resources/*`;
  - `backend/app/Policies/*`;
  - `backend/routes/api/v1.php`.
- **Contract en config:**
  - `backend/openapi/v1.yaml`: 31 nieuwe operaties, tags Catalog en
    Inventory;
  - `backend/lang/{en,nl,fr}/{events,inventory}.php`;
  - `backend/config/ticketos.php`: inventory, events, support en rate
    limits;
  - `backend/.env.example`.
- **Tests:**
  - `backend/tests/Feature/{Catalog,Inventory,Concurrency}/*`;
  - `backend/tests/Unit/Catalog/*`;
  - `backend/tests/Concurrency/{reserve-worker,http-burst}.php`;
  - `backend/tests/Concerns/BuildsCatalog.php`.
- **Seeder:** `backend/database/seeders/DemoCatalogSeeder.php`.
- **Web:**
  - `packages/shared/src/{money.ts,api/types.ts,i18n/messages/*}`;
  - `apps/organizer/src/{api.ts,router.ts,components/EventsPanel.vue,pages/EventPage.vue,pages/OrganizationPage.vue}`.
- **CI:** `.github/workflows/backend.yml` gebruikt MariaDB 13.1 en
  Redis 8.12 (gepind op digest), gelijk aan de lokale stack.
- **Docs:**
  - ADR-0012;
  - `docs/TICKETOS_DATABASE.md` en `docs/TICKETOS_API.md`;
  - de securitydocs;
  - `backend/app/Domain/README.md`;
  - deze sprintdocs;
  - de correcties in `SPRINT_0_LOCAL_TESTING.md`;
  - `CHANGELOG.md`.

## 4. Migraties

| Migratie | Inhoud |
| --- | --- |
| `2026_12_16_000100_create_venues_events_and_zones_tables` | `venues`, `events`, `event_localizations`, `access_zones`; foreign key `membership_roles.event_id → events` |
| `2026_12_16_000200_create_ticket_catalog_and_inventory_tables` | `sales_channels`, `ticket_types`, `ticket_type_localizations`, `ticket_type_zones`, `ticket_type_sales_channels`, `ticket_price_rules`, `inventory` + `inventory_quantities_check` |
| `2026_12_16_000300_create_promotions_and_reservations_tables` | `promotions` + `promotions_usage_check`, `promotion_ticket_types`, `reservations`, `reservation_items` |

- Totaal zijn er nu 14 migraties.
- Alle migraties zijn reversibel (`down()`); rollback is getest op `ticketos_testing` met
  `migrate:rollback --step=3` en daarna `migrate` (exit 0).
- Elke tenantgebonden tabel heeft `organization_id` met een foreign key.

## 5. Testresultaten

Omgeving:

- de lokale Docker-stack: PHP 8.4 (container), MariaDB 13.1.2
  (`ticketos_testing`) en Redis 8.12;
- Node 22 op de host voor de frontend.

| Commando | Resultaat | Exit |
| --- | --- | --- |
| `docker compose exec -T app php artisan test` | **276 passed** (3578 assertions), 47,7 s | 0 |
| `docker compose exec -T app php artisan test --filter='Catalog\|Reservation\|EventStatus\|PriceCalculator'` | 96 passed (1913 assertions) | 0 |
| `docker compose exec -T app php artisan test --group=concurrency` | 6 passed (958 assertions), 24,3 s; 3× herhaald met identieke uitkomst | 0 |
| `php vendor/bin/pint --test` (backend) | passed | 0 |
| `npm run check` (ESLint, vue-tsc, Vitest, build van 3 apps) | passed; Vitest: shared 45, organizer 10, platform 4, storefront 1 | 0 |
| `npx @redocly/cli@2.91.0 lint openapi/v1.yaml` | valid; 2 warnings die al bestonden (Sprint 0/1) | 0 |
| OpenAPI-contracttest (in de backendsuite) | passed | 0 |
| HTTP-burst: 100 parallelle requests via Nginx (§5.3) | 10× `201`, 90× `409 inventory_unavailable` | 0 |
| Browsercheck organisatorportaal (Playwright, Chromium) | events lijsten, event openen, ticket type aanmaken (`12,50` → `€12.50`) | 0 |
| Flutter `analyze`/`test` | NOT RUN in deze sprint (de mobiele app is niet gewijzigd) | — |

### 5.1 Regel- en foutpadtests

| Suite | Tests | Wat ze bewijzen |
| --- | --- | --- |
| `ReservationApiTest` | 15 | server-side prijzen, genegeerde clientprijzen, geen gedeeltelijke hold, idempotente retry, conflict bij een andere payload, verplichte en gevalideerde key, vrijgave precies één keer, omgezet = niet vrij te geven, lazy expiry, kanaal per actor, scope- en permissionweigering, eigen reservaties, tenantisolatie, geen persoonsgegevens |
| `ReservationRulesTest` | 22 | gesloten verkoopvensters (event en type), event niet op verkoop (draft, gepauzeerd, uitverkocht, geannuleerd), min/max per type en per order, verborgen type met en zonder code, kanaalbeperking, promotie (verlopen, verkeerde scope, uitgeput, percentage-afronding, vaste korting begrensd), prijsregel early/late |
| `ReservationExpiryTest` | 9 | expiry via command, precies één keer (tweede run doet niets), promotiegebruik terug, geen expiry vóór de deadline, batchlimiet, vrijgave na de deadline telt als `expired`, annuleren van een event geeft alles vrij |
| `EventApiTest` / `TicketTypeApiTest` | 12 / 9 | CRUD, lifecycle-overgangen en ongeldige overgangen, tijdzones (ook tijden zonder offset), publiceren zonder ticket types geweigerd, capaciteit niet onder het toegewezen aantal, presale-hash nooit in de response |
| `CatalogTenantIsolationTest` | 4 | B kan geen enkele resource van A lezen of wijzigen (owner en API-key), lijsten lekken niets, ids van A in een body bij B zijn onbekend |
| `PriceCalculatorTest` / `EventStatusTest` (unit) | 7 / 2 | afronding half-up in basispunten, vaste korting begrensd, regelprioriteit, toegelaten statusovergangen |
| `DemoSeederTest` | 1 | de seeder draait twee keer zonder duplicaten |

### 5.2 Concurrencytest: methode

`tests/Feature/Concurrency/ParallelReservationTest.php`, groep
`concurrency`.

**Echte processen, geen threads of mocks:**

- de test start N aparte PHP-processen via `proc_open`
  (`tests/Concurrency/reserve-worker.php`);
- elk proces boot Laravel en opent een eigen MariaDB-connectie;
- elk proces roept de echte `ReservationService` aan.

**Gelijktijdige start (barrière):**

1. elke worker opent eerst zijn DB-connectie en meldt `READY`;
2. als alle workers klaar zijn, maakt de test één go-bestand aan;
3. alle workers starten binnen dezelfde milliseconden.

**Geen testtransactie:** de test gebruikt geen `RefreshDatabase`, omdat
die parallelle processen elkaars data zou verbergen. De tabellen worden
vóór en na elke test geleegd. De worker weigert te draaien als de
database niet op `_testing` eindigt.

**Controles na elk scenario:**

- uitkomsten per worker: succes, foutcode en replay;
- daarna een nieuwe lezing uit de database:
  - `reserved + sold <= total` en geen negatieve waarden;
  - `reserved` is gelijk aan de som van alle actieve
    reservatie-items;
  - het promotiegebruik is gelijk aan het aantal actieve reservaties met
    die promotie;
  - geen enkele reservatie heeft twee eindstatussen.

### 5.3 Concurrencytest: resultaten

Elk scenario is 3× gedraaid, telkens met identieke uitkomst.

| Scenario | Workers | Voorraad | Uitkomst |
| --- | --- | --- | --- |
| Laatste tickets | 100 × 1 stuk | 10 | 10 gereserveerd, 90× `inventory_unavailable`; `reserved=10`, `available=0` |
| Paren | 60 × 2 stuks | 25 | 12 gereserveerd (24 stuks), 48 geweigerd; 1 ticket blijft over, geen gedeeltelijke hold |
| Multi-item in omgekeerde volgorde (A+B en B+A) | 80 | 30 + 30 | 30 gereserveerd, 50 geweigerd, **0 deadlocks** door de vaste lockvolgorde |
| Retries met één idempotency key | 50 | 10 | 1 reservatie, 49× replay van dezelfde reservatie; `reserved=1` |
| Promotielimiet | 50 | ruim | limiet 5: 5 gereserveerd, 45× `promotion_exhausted`; `usage_count=5` |
| Expiry-race | 20× expire, 30× release, 30× convert, op 30 verlopen reservaties | 30 | alle 30 precies één keer `expired`, alle convert-pogingen geweigerd, `reserved=0`, promotiegebruik 0 |

**Mutatiecheck (bewijs dat de test iets meet):** met de
`lockForUpdate` op de inventory weggehaald faalt de suite met
"Inventory invariant would be violated". De code is daarna hersteld.

**HTTP-niveau:**

- `tests/Concurrency/http-burst.php` stuurt met `curl_multi` 100
  gelijktijdige requests via Nginx naar `LAST10` (10 stuks), elk met
  een eigen idempotency key.
- Resultaat: 10× `201`, 90× `409 inventory_unavailable`. Daarna gold
  `reserved=10`, `available=0`, en de uitvoer gaf `RESULT OK`.
- De scheduler heeft de 10 holds na 15 minuten vrijgegeven (§8).

**Gevonden en opgelost:**

- Onder REPEATABLE READ gaf MariaDB 13.1 (met
  `innodb_snapshot_isolation=ON`) fout 1020 bij 30–50 % van de geldige
  reservaties.
- Opgelost met READ COMMITTED in `RowLockingTransaction`, met retry bij
  deadlocks (ADR-0012 §6).
- Er was nooit oververkoop: de conditionele update en de CHECK hielden
  stand.

## 6. Docker-instructies

Zie [SPRINT_2_LOCAL_TESTING.md](SPRINT_2_LOCAL_TESTING.md), stap voor
stap. Kort:

```bash
docker compose up -d --wait
```

```bash
docker compose exec app php artisan migrate --seed
```

```bash
docker compose exec app php artisan test
```

```bash
docker compose exec app php artisan test --group=concurrency
```

## 7. Accounts (synthetisch, alleen lokaal)

De accounts van Sprint 1 blijven ongewijzigd (wachtwoord
`TicketOS-demo-2026`):

- `owner.a@example.test`: alle rechten op de catalogus van A;
- `events.a@example.test`: `event_manager`;
- `seller.a@example.test`: `ticket_seller`, reserveert via de kassa;
- `owner.b@example.test`: organisatie B.

Presale-code in de demo: `DEMO-PRESALE`. Promotiecode: `DEMO10`.

## 8. Fouten gevonden en opgelost tijdens de sprint

| Fout | Oplossing |
| --- | --- |
| Fout 1020 "Record has changed since last read" onder parallelle last | READ COMMITTED voor transacties met row locks, plus retry met backoff (`RowLockingTransaction`) |
| `ticketos:reservations-expire --limit=0` liep oneindig | De limiet wordt minstens 1 |
| `updateOrCreate` op modellen met `$guarded=['*']` gooide een mass-assignment-fout | Expliciet opzoeken plus `forceFill` |
| Een setup-fout in de isolatietest gaf een vals-positieve 200 | Ids worden in de setup gecontroleerd en de 422-asserties zijn veldspecifiek |
| De sleutels van `AvailabilityService` weken af van OpenAPI | Hernoemd naar `total/reserved/sold/available` |
| `datetime-local` uit de UI werd als UTC gelezen | Tijden zonder offset worden gelezen in de tijdzone van het event, met een test |
| UI: de kolommen "Beschikbaar" en "Status" plakten aan elkaar | Opvulling toegevoegd (gevonden in de browsercheck) |
| CI-stap `composer audit` faalde op de PR: 25 Symfony-advisories, gepubliceerd op 2026-12-16 | Gerichte patch-update van `symfony/{error-handler,http-foundation,http-kernel,mailer,mime,routing}` van 7.4.26 naar 7.4.27; geen andere dependencywijzigingen. Na de update is de audit schoon en slagen alle 276 tests en de concurrencygroep opnieuw |

## 9. Git, push en PR

- Commits staan op `claude/zealous-cerf-2dbawz`, in Conventional
  Commits-stijl.
- De status van push en PR staat in het eindverslag van de sessie. Dit
  bestand wordt vóór de push gecommit en kan de uiteindelijke PR-link
  dus niet bevatten.

## 10. Open punten en risico's

- **ADR-0012 is aanvaard** (2026-12-16). Daarmee zijn deze punten
  goedgekeurd:
  - geneste routes;
  - tijden zonder offset als lokale eventtijd;
  - READ COMMITTED voor transacties met row locks;
  - bruto prijzen;
  - geen kanaalquota.
- **Uitgesteld (ADR-0012 §11):**
  - maximum per klant (customers volgen in Sprint 3);
  - seizoenspassen over meerdere events;
  - dynamische prijzen;
  - een API om event-gebonden rollen toe te kennen;
  - btw-opsplitsing;
  - de generieke idempotency-tabel.
- **Storefrontkanalen** (`marketplace`, `organizer_store`) hebben nog
  geen publieke checkout. Die komt in Sprint 3; de engine ondersteunt
  ze al.
- **`convert`** (reservatie → order) is gebouwd en getest. De
  orderflow die het aanroept komt in Sprint 3.
- **Concurrencytests in CI:** de groep `concurrency` is niet
  uitgesloten in `phpunit.xml`. Ze draait dus mee met
  `php artisan test` in CI, op MariaDB 13.1. Een aparte job met hogere
  parallelliteit en meer herhalingen is aanbevolen vóór GA.
- **Flutter:** niet gewijzigd en niet opnieuw getest in deze sprint
  (NOT RUN).
- **Penetratietest of externe review:** NOT RUN.
