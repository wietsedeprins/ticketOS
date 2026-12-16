# ADR-0012: Eventcatalogus en centrale voorraad-/reservatie-engine (Sprint 2)

- **Status:** Proposed — wacht op goedkeuring van de producteigenaar
- **Datum:** 2026-12-16
- **Beslissers:** producteigenaar (goedkeuring), ontwikkelteam (voorstel)
- **Gerelateerd:** PRD §4.3–§4.6, Architecture §5–§7, Database §4–§7,
  API §3–§4, ADR-0002, ADR-0003, ADR-0010, ADR-0011

## Context

Sprint 2 levert events, de ticketcatalogus en de voorraad- en
reservatie-engine die alle verkoopkanalen delen. CLAUDE.md §6 vraagt
atomaire reservaties zonder read-then-write races, idempotency en
reservaties die betrouwbaar vrijkomen. Op een paar punten zijn de
basisdocumenten niet concreet genoeg of wijken ze af van wat veilig te
bouwen is. Die punten leggen we hier vast.

## Beslissing

### 1. Modules en routes

- Nieuwe modules: `Events` (venues, events, zones, lifecycle),
  `Ticketing` (ticket types, prijsregels, verkoopkanalen), `Marketing`
  (promoties) en `Inventory` (voorraad, reservaties, expiry).
- Alle catalogus- en reservatieroutes zijn genest onder
  `/organizations/{organization}/…`, met
  `events/{event}/ticket-types/{ticketType}`, enzovoort.
- De API-doc noemt platte routes zoals `/events/{id}` en
  `/reservations`. Bij de geneste vorm leidt de tenantcontext-middleware
  (ADR-0011) de tenant af uit de route en de membership. Scoped bindings
  laten een event van tenant B onder tenant A nooit resolven (404).
- Platte publieke routes volgen met de storefront.

### 2. Tijd

- Alle tijdstippen worden opgeslagen als UTC `DATETIME`, met de
  IANA-tijdzone van het event in een aparte kolom.
- Een ISO-tijd zonder offset (zoals `2027-07-10T18:00`, de waarde van een
  `datetime-local`-veld) wordt gelezen in de tijdzone van het event. Die
  komt uit de gevalideerde body, anders het bestaande event, de venue, de
  organisatie of UTC, in die volgorde.
- Een expliciete offset wint altijd.

### 3. Geld

- Bedragen zijn integer minor units met een ISO-4217-code. EUR is de
  enige toegestane munt in config.
- Prijzen zijn bruto (incl. btw). De btw-opsplitsing komt met orders en
  facturatie (Sprint 3 en 5).
- Percentages staan in basispunten en worden per regel half-up afgerond.
  Een vaste korting is per stuk begrensd op de eenheidsprijs.

### 4. Eén voorraad

- Er is precies één `inventory`-rij per ticket type
  (`total/reserved/sold`), gedeeld door marketplace, webshop, API en
  kassa.
- Kanaalquota (`inventory_allocations`) zijn uitgesteld. Kanalen bepalen
  alleen waar een ticket type verkocht mag worden, niet hoeveel.
- De database bewaakt de invariant zelf, met unsigned kolommen en
  `CHECK (reserved_quantity + sold_quantity <= total_quantity)`.

### 5. Concurrency

Reservaties gebruiken conditionele updates
(`UPDATE … SET reserved = reserved + n WHERE reserved + sold + n <= total`)
binnen transacties. De vaste lockvolgorde is:

1. reservatie `FOR UPDATE` (bij vrijgeven, verlopen of omzetten);
2. event `LOCK IN SHARE MODE` bij reserveren, `FOR UPDATE` bij
   lifecycle- en capaciteitswijzigingen;
3. inventory-rijen `FOR UPDATE`, oplopend op id;
4. promotie `FOR UPDATE`.

Pas daarna worden nieuwe rijen ingevoegd.

### 6. Isolatieniveau

- De transacties die rijen locken draaien op **READ COMMITTED**, via
  `RowLockingTransaction`: maximaal 5 pogingen, met backoff en jitter bij
  deadlocks of lock-timeouts.
- Reden: MariaDB 11.8+ zet `innodb_snapshot_isolation=ON`. Onder
  REPEATABLE READ geeft een `SELECT … FOR UPDATE` op een rij die sinds de
  snapshot veranderd is dan fout 1020 ("Record has changed since last
  read"). In de echte parallelle tests liet dat 30–50 % van de geldige
  reservaties falen.
- Onder READ COMMITTED leest een locking read de laatste gecommitte
  versie. De conditionele update en de CHECK-constraint blijven de
  harde garantie.
- De rest van de applicatie blijft op het standaardniveau.

### 7. Idempotency

Een reservatie vereist de header `Idempotency-Key`. De sleutel is uniek
per `(organization_id, idempotency_key)`, samen met een SHA-256
`request_hash` over actor en genormaliseerde payload.

| Situatie | Gevolg |
| --- | --- |
| Zelfde verzoek opnieuw | dezelfde reservatie, `200` met `Idempotent-Replayed: true` |
| Andere payload | `409 idempotency_key_conflict` |
| Gelijktijdige dubbele insert | unique violation; de engine laadt opnieuw en speelt af |

De generieke tabel `idempotency_records` komt pas met orders en
betalingen. Voor reservaties volstaat de unieke sleutel op de rij zelf.

### 8. Statussen

- **Reservatie:**
  - `active` gaat precies één keer naar `released`, `expired` of
    `converted`.
  - Vrijgeven na de deadline wordt geregistreerd als `expired`.
  - Vrijgeven is idempotent.
  - Een omgezette reservatie geeft `409 reservation_not_active`.
- **Expiry:**
  - De scheduler draait `ticketos:reservations-expire` elke minuut.
  - Lezen roept daarnaast lazy `expireIfDue` aan.
  - De TTL is 15 minuten en komt uit config. De client kan die niet
    kiezen of verlengen.
- **Event:**
  - Statussen: `draft → scheduled → published ⇄ sales_paused / sold_out`,
    daarna `completed` of `cancelled`.
  - Alleen `published` neemt reservaties aan.
  - `cancelled` geeft alle actieve reservaties vrij.

### 9. Kanalen en actoren

- API-keys reserveren alleen via een `partner_api`-kanaal.
- Leden met `tickets.sell` reserveren via een `pos`-kanaal (kassa).
- Storefrontkanalen (`marketplace`, `organizer_store`) worden pas
  bruikbaar met de publieke checkout (Sprint 3).
- Elke organisatie krijgt bij aanmaak vier standaardkanalen.

### 10. Prijzen

- De actieve prijsregel met de hoogste prioriteit wint, bij gelijke
  prioriteit de nieuwste. Zonder actieve regel geldt de basisprijs.
- Prijsvelden die de client meestuurt worden genegeerd.

### 11. Uitgesteld

- maximum per klant: vereist customers (Sprint 3);
- seizoenspassen over meerdere events;
- dynamische prijzen;
- een API om event-gebonden rollen toe te kennen: de permission-resolutie
  per event bestaat al;
- btw-opsplitsing;
- kanaalquota;
- de generieke idempotency-tabel.

## Alternatieven

| Optie | Voordelen | Nadelen |
| ----- | --------- | ------- |
| Aparte voorraad per kanaal | Eenvoudige kanaalquota | Oververkoop tussen kanalen, verboden door PRD en CLAUDE.md |
| Redis-tellers als voorraad | Snel | Twee bronnen van waarheid; herstel na crash is complex |
| Optimistic locking op `version` | Geen locks | Veel retries bij hoge contentie op het laatste ticket |
| REPEATABLE READ met snapshot isolation | Standaard | Fout 1020 onder contentie (gemeten) |
| `innodb_snapshot_isolation=OFF` globaal | Geen codewijziging | Server-setting, verzwakt andere garanties stil, niet afdwingbaar bij beheerde DB's |

## Gevolgen

- **Positief:** één engine voor alle kanalen. Oververkoop wordt door de
  database zelf geweigerd. De tests met 50–100 echte parallelle processen
  slagen herhaalbaar.
- **Negatief / risico's:**
  - Geneste routes wijken af van de API-doc; de doc is bijgewerkt.
  - Een tijd zonder offset is lokale eventtijd. Clients moeten dat weten;
    het staat in OpenAPI.
  - READ COMMITTED is een bewuste uitzondering op het standaard
    isolatieniveau.
- **Nu te doen:** migraties `2026_12_16_*`, OpenAPI, de DB- en API-docs,
  de permissiematrix en het sprintrapport. Alles is bijgewerkt in
  Sprint 2.

## Validatie

- `php artisan test --group=concurrency` met echte parallelle
  PHP-processen tegen MariaDB.
- De HTTP-burst (`tests/Concurrency/http-burst.php`) via Nginx.
- De invariant wordt na elk scenario gecontroleerd.
- Herzien wanneer orders en betalingen worden gebouwd (Sprint 3).
