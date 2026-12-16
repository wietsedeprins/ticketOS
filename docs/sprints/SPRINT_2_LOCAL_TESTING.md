# Sprint 2 — Lokale testhandleiding

Doel: op je eigen machine (Mac Apple Silicon, Intel-Mac of Linux)
uitsluitend via Docker aantonen dat Sprint 2 werkt:

- events en de ticketcatalogus;
- één gedeelde voorraad;
- reservaties met idempotency en expiry;
- geen oververkoop onder parallelle last.

Je hebt geen lokale PHP, Node, MariaDB of Redis nodig. Meer informatie:

- algemene uitleg en poorten: [`docs/LOCAL_DEVELOPMENT.md`](../LOCAL_DEVELOPMENT.md);
- de Sprint 1-checks (login, tenantisolatie, API-keys, support):
  [`SPRINT_1_LOCAL_TESTING.md`](SPRINT_1_LOCAL_TESTING.md).

## 0. Vereisten

- Docker Desktop (of Docker Engine) met Compose v2.20+
  (`docker compose version`).
- Git en ongeveer 5 GB vrije schijf.
- Vrije poorten 8080, 5173–5175, 8025, 8333, 33060 en 63790.
- Geef Docker Desktop minstens 4 CPU's en 6 GB geheugen. De
  concurrencytest start 100 PHP-processen tegelijk.

## 1. Clone en branch

```bash
git clone https://github.com/wietsedeprins/ticketOS.git ticketos-sprint2
```

```bash
cd ticketos-sprint2
```

```bash
git checkout claude/zealous-cerf-2dbawz
```

Na de merge gebruik je gewoon `main`.

Heb je al een clone van Sprint 0 of 1? Gebruik dan:

```bash
git fetch origin && git checkout claude/zealous-cerf-2dbawz && git pull
```

## 2. Configuratie

```bash
cp backend/.env.example backend/.env
```

Alleen op Linux (bestandsrechten):

```bash
cp .env.example .env && sed -i "s/^HOST_UID=.*/HOST_UID=$(id -u)/; s/^HOST_GID=.*/HOST_GID=$(id -g)/" .env
```

Een bestaande `backend/.env` van Sprint 0 of 1 werkt nog: de nieuwe
variabelen hebben veilige defaults. Wil je ze expliciet zien, kopieer
dan het blok `# --- Catalog & inventory (Sprint 2 …` uit
`backend/.env.example`. Het bevat de reservatieduur (15 min), het
maximum per order, de munt en de rate limit voor reservaties.

> Gebruik in de browser **`localhost`**, niet `127.0.0.1`
> (sessiecookie en CSRF).

## 3. Bouwen en starten

```bash
docker compose build
```

```bash
docker compose up -d --wait
```

```bash
docker compose ps
```

Verwacht:

- `app`, `queue`, `scheduler`, `nginx`, `mariadb`, `redis`, `mailpit`,
  `s3` en `frontend` staan op `Up … (healthy)`;
- `s3-init` staat op `Exited (0)`.

De **scheduler** is nodig voor deze sprint: hij geeft elke minuut
verlopen reservaties vrij en publiceert geplande events.

## 4. Migraties en demo-data

```bash
docker compose exec app php artisan migrate --seed
```

Verwacht:

- 3 nieuwe migraties `2026_12_16_000100 … 000300` op `DONE` (14 in
  totaal);
- de melding `Seeded demo catalog: "Demo Summer Festival" (A, published), …`.

De seeder is idempotent: een tweede run slaat bestaande data over.

Helemaal opnieuw beginnen. **Dit wist alle data in de lokale database
`ticketos`:**

```bash
docker compose exec app php artisan migrate:fresh --seed
```

**Demo-catalogus (synthetisch):**

- **Demo Festival A, *Demo Summer Festival*** (gepubliceerd):
  - venue *Demo Arena*, zones MAIN, VIP en BACKSTAGE;
  - ticket types:

    | Code | Wat |
    | --- | --- |
    | `WEEKEND` | met een early-bird- en een late-prijsregel |
    | `DAY1` | dagticket |
    | `VIP` | VIP |
    | `GROUP4` | groepsticket, 4 personen |
    | `PRESALE` | verborgen, code `DEMO-PRESALE` |
    | `KIDS` | gratis registratie |
    | `LAST10` | slechts 10 stuks, voor de concurrencytest |

  - promotiecode `DEMO10` (10 %, maximaal 100 keer).
- **Demo Festival A, *Demo Winter Club Night*:** draft.
- **Demo Club B, *Demo Club Night B*:** gepubliceerd.

## 5. Testaccounts (synthetisch, alleen lokaal)

Wachtwoord voor alle accounts: `TicketOS-demo-2026`

| Account | Wat je ermee test |
|---|---|
| `owner.a@example.test` | alles op de catalogus van A |
| `events.a@example.test` | `event_manager`: events en ticket types beheren, geen promoties |
| `seller.a@example.test` | `ticket_seller`: alleen lezen in het portaal, reserveren via de kassa |
| `scanner.a@example.test` | ziet events, kan niets beheren |
| `owner.b@example.test` | organisatie B, voor de tenantisolatie |

## 6. Testen in de browser: http://localhost:5174

1. **Aanmelden** als `owner.a@example.test` en bij *Demo Festival A* op
   **Openen** klikken.
   - Verwacht: het tabblad **Events** staat eerst, met 2 events.
   - De tijden staan in de tijdzone van het event (Europe/Brussels).
2. **Event openen** (*Demo Summer Festival*). Verwacht:
   - status *In verkoop* en de knoppen *Verkoop pauzeren*, *Uitverkocht
     markeren*, *Afgelopen markeren* en *Evenement annuleren*;
   - een tabel met 7 ticket types en per type totaal, gereserveerd,
     verkocht en beschikbaar.
3. **Ticket type aanmaken.** Vul in:
   - code `TEST1`, naam *Test*;
   - prijs `12,50`, aantal `5`.

   Druk op *Aanmaken*. Verwacht: een nieuwe rij met `€ 12,50` en 5
   beschikbaar.
4. **Prijsvalidatie.** Probeer prijs `12.345` of `abc`. Verwacht: de
   melding "Geef een bedrag zoals 49,50 (maximaal twee decimalen)." en
   geen request naar de server. Prijzen gaan
   als gehele centen naar de API.
5. **Lifecycle.** Klik *Verkoop pauzeren*: de status wordt *Verkoop
   gepauzeerd*. Klik dan *Verkoop hervatten*.
6. **Nieuw event.** Ga terug naar de organisatie en maak een event aan:
   - begin `18:00` en einde `23:00`, tijdzone `Europe/Brussels`;
   - verwacht: in de lijst staat 18:00, niet 19:00 of 17:00.
7. **Rechten.** Meld aan als `scanner.a@example.test`. Verwacht:
   - je ziet de events;
   - je ziet geen formulieren en geen lifecycle-knoppen.
8. **Taal.** Wissel NL, FR en EN. Alle teksten en statussen worden
   vertaald.

## 7. Testen met curl (API)

Shellvariabelen gelden per terminalsessie. Voer de blokken in volgorde
uit.

### 7.1 Inloggen en ids ophalen

```bash
B=http://localhost:8080/api/v1
```

```bash
TOKEN=$(curl -s -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"email":"owner.a@example.test","password":"TicketOS-demo-2026","device_name":"curl"}' $B/auth/tokens | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['access_token'])"); echo ${TOKEN:0:8}
```

```bash
ORG_A=$(curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $B/me | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['memberships'][0]['organization']['id'])"); echo $ORG_A
```

```bash
EVENT=$(curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' "$B/organizations/$ORG_A/events?status=published" | python3 -c "import json,sys;print(json.load(sys.stdin)['data'][0]['id'])"); echo $EVENT
```

### 7.2 Beschikbaarheid en kanalen

```bash
curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $B/organizations/$ORG_A/events/$EVENT/availability | python3 -c "
import json,sys
for t in json.load(sys.stdin)['data']['ticket_types']: print(t['code'], t['current_price_minor'], t['total'], t['reserved'], t['sold'], t['available'], t['on_sale'])"
```

Verwacht: per ticket type de code, de prijs in centen en de vier
tellers. `WEEKEND` staat bijvoorbeeld op `6900` (early-bird-regel), niet
op de basisprijs.

```bash
curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $B/organizations/$ORG_A/sales-channels | python3 -c "import json,sys;[print(c['attributes']['key'], c['attributes']['channel_type']) for c in json.load(sys.stdin)['data']]"
```

Verwacht: `marketplace`, `organizer_store`, `partner_api` en
`box_office (pos)`. Alle kanalen delen dezelfde voorraad.

### 7.3 API-key voor een partner

```bash
KEY=$(curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"name":"Sprint 2 partner","scopes":["events:read","orders:create","orders:read"]}' $B/organizations/$ORG_A/api-credentials | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['attributes']['key'])"); echo ${KEY:0:12}…
```

```bash
TT=$(curl -s -H "X-API-Key: $KEY" -H 'Accept: application/json' $B/organizations/$ORG_A/events/$EVENT/ticket-types | python3 -c "import json,sys;print([t['id'] for t in json.load(sys.stdin)['data'] if t['attributes']['code']=='WEEKEND'][0])"); echo $TT
```

### 7.4 Reserveren, prijsmanipulatie en idempotency

De body hieronder stuurt bewust een valse prijs mee (`unit_price_minor: 1`):

```bash
BODY="{\"event_id\":\"$EVENT\",\"sales_channel\":\"partner_api\",\"promotion_code\":\"DEMO10\",\"items\":[{\"ticket_type_id\":\"$TT\",\"quantity\":2,\"unit_price_minor\":1}]}"
```

```bash
curl -s -i -H "X-API-Key: $KEY" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-res-001' -d "$BODY" $B/organizations/$ORG_A/reservations
```

Verwacht:

- `HTTP/1.1 201 Created` en `Idempotent-Replayed: false`;
- `subtotal_minor: 13800` (2 × 6900), `discount_minor: 1380` en
  `total_minor: 12420`;
- de valse prijs wordt genegeerd;
- `expires_at` ligt 15 minuten in de toekomst.

Zelfde request nog eens (retry):

```bash
curl -s -D - -o /dev/null -H "X-API-Key: $KEY" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-res-001' -d "$BODY" $B/organizations/$ORG_A/reservations | grep -iE "^HTTP|idempotent"
```

Verwacht: `200 OK` en `Idempotent-Replayed: true`. Er komt geen tweede
reservatie bij.

Dezelfde key met een andere payload:

```bash
curl -s -H "X-API-Key: $KEY" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-res-001' -d "${BODY/\"quantity\":2/\"quantity\":3}" $B/organizations/$ORG_A/reservations | python3 -c "import json,sys;print(json.load(sys.stdin)['error']['code'])"
```

Verwacht: `idempotency_key_conflict`.

Zonder key:

```bash
curl -s -H "X-API-Key: $KEY" -H 'Accept: application/json' -H 'Content-Type: application/json' -d "$BODY" $B/organizations/$ORG_A/reservations | python3 -c "import json,sys;print(json.load(sys.stdin)['error']['code'])"
```

Verwacht: `idempotency_key_required`.

### 7.5 Vrijgeven (exact één keer)

```bash
RID=$(curl -s -H "X-API-Key: $KEY" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-res-001' -d "$BODY" $B/organizations/$ORG_A/reservations | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['id'])"); echo $RID
```

Voer het volgende commando twee keer uit:

```bash
curl -s -X DELETE -H "X-API-Key: $KEY" -H 'Accept: application/json' $B/organizations/$ORG_A/reservations/$RID | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['attributes']['status'])"
```

Verwacht: beide keren `released`. In §7.2 staat `WEEKEND` weer op
`reserved 0`: de voorraad is één keer teruggegeven, niet twee keer.

### 7.6 Presale-code

```bash
PRE=$(docker compose exec -T mariadb mariadb -uticketos -pticketos-local-only ticketos -N -e "SELECT public_id FROM ticket_types WHERE code='PRESALE'" | tr -d '\r'); echo $PRE
```

Zonder code:

```bash
curl -s -H "X-API-Key: $KEY" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-pre-001' -d "{\"event_id\":\"$EVENT\",\"sales_channel\":\"partner_api\",\"items\":[{\"ticket_type_id\":\"$PRE\",\"quantity\":1}]}" $B/organizations/$ORG_A/reservations | python3 -c "import json,sys;d=json.load(sys.stdin);print(d.get('error',{}).get('code') or d['data']['attributes']['status'])"
```

Verwacht: `ticket_type_unavailable`. Het bestaan van het type lekt niet.

Met code:

```bash
curl -s -H "X-API-Key: $KEY" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-pre-002' -d "{\"event_id\":\"$EVENT\",\"sales_channel\":\"partner_api\",\"access_code\":\"DEMO-PRESALE\",\"items\":[{\"ticket_type_id\":\"$PRE\",\"quantity\":1}]}" $B/organizations/$ORG_A/reservations | python3 -c "import json,sys;d=json.load(sys.stdin);print(d.get('error',{}).get('code') or d['data']['attributes']['status'])"
```

Verwacht: `active`.

### 7.7 Tenantisolatie

```bash
EVENT_B=$(docker compose exec -T mariadb mariadb -uticketos -pticketos-local-only ticketos -N -e "SELECT public_id FROM events WHERE name='Demo Club Night B'" | tr -d '\r'); echo $EVENT_B
```

```bash
curl -s -o /dev/null -w "%{http_code}\n" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $B/organizations/$ORG_A/events/$EVENT_B
```

Verwacht: `404`. Een event van B onder de URL van A bestaat niet.

### 7.8 Expiry (vrijgave na 15 minuten)

Reserveer 1 ticket en noteer de reservatie:

```bash
curl -s -H "X-API-Key: $KEY" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-exp-001' -d "{\"event_id\":\"$EVENT\",\"sales_channel\":\"partner_api\",\"items\":[{\"ticket_type_id\":\"$TT\",\"quantity\":1}]}" $B/organizations/$ORG_A/reservations | python3 -c "import json,sys;d=json.load(sys.stdin)['data'];print(d['id'], d['attributes']['expires_at'])"
```

Na `expires_at` (+ hooguit 1 minuut voor de scheduler):

```bash
docker compose exec mariadb mariadb -uticketos -pticketos-local-only ticketos -e "SELECT status, COUNT(*) FROM reservations GROUP BY status;"
```

Verwacht: de reservatie staat op `expired`, en `WEEKEND` staat in §7.2
weer op `reserved 0`. Wil je niet wachten, dan kun je de job handmatig
draaien. Die geeft alleen reservaties vrij waarvan de deadline al
voorbij is:

```bash
docker compose exec app php artisan ticketos:reservations-expire
```

## 8. Concurrency: geen oververkoop

### 8.1 Geautomatiseerd (aanbevolen)

```bash
docker compose exec app php artisan test --group=concurrency
```

Verwacht: `6 passed`, in ongeveer 25 seconden. De test start echte
parallelle PHP-processen tegen MariaDB:

- 100 kopers voor 10 tickets;
- 60 kopers van 2 voor 25 tickets;
- 80 orders met meerdere items in omgekeerde volgorde;
- 50 retries met één idempotency key;
- een promotielimiet onder contentie;
- een race tussen expiry, vrijgave en omzetting.

Na elk scenario controleert de test opnieuw in de database dat
`reserved + sold <= total` blijft. De test draait alleen op
`ticketos_testing`; je lokale data blijft onaangeroerd.

### 8.2 Via HTTP (100 parallelle requests via Nginx)

Dit verbruikt de 10 tickets van `LAST10` in je lokale database. Na 15
minuten geeft de scheduler ze vrij.

```bash
docker compose exec app php tests/Concurrency/http-burst.php --key="$KEY" --n=100 --code=LAST10
```

Verwacht: `201` precies 10×, `409 inventory_unavailable` 90×, daarna
`available 0` en `RESULT OK`.

Tweede run binnen 15 minuten:

- `201` 0×, want alles is gereserveerd;
- toch `RESULT OK`, want de voorraad is niet gegroeid.
- Start je de tweede run binnen dezelfde minuut, dan krijg je vooral
  `429 too_many_requests`. Dat is de rate limit voor reservaties: 120
  per minuut per API-key of gebruiker
  (`TICKETOS_RATE_LIMIT_RESERVATIONS_PER_MINUTE`). De rest geeft
  `409 inventory_unavailable`. Wacht een minuut voor een zuivere
  `409`-run.

Na 15–16 minuten staat `LAST10` weer op `available 10`.

## 9. Geautomatiseerde tests

Backend (276 tests, MariaDB `ticketos_testing` en Redis):

```bash
docker compose exec app php artisan test
```

Alleen de Sprint 2-suites:

```bash
docker compose exec app php artisan test --filter='Catalog|Reservation|EventStatus|PriceCalculator'
```

Codestijl:

```bash
docker compose exec app ./vendor/bin/pint --test
```

Frontend (ESLint, vue-tsc, Vitest en de productiebuild van de drie apps):

```bash
docker compose exec frontend npm run check
```

Migratie-rollback van Sprint 2 op de testdatabase. Je lokale data blijft
onaangeroerd:

```bash
docker compose exec -e DB_DATABASE=ticketos_testing app sh -c 'php artisan migrate:rollback --step=3 --force && php artisan migrate --force'
```

## 10. Logs

```bash
docker compose logs --tail=100 scheduler
```

Verwacht: elke minuut `ticketos:reservations-expire` en
`ticketos:events-publish-scheduled` op `DONE`.

```bash
docker compose logs --tail=200 app nginx queue
```

Logs bevatten geen API-keys, presale-codes of persoonsgegevens.
Reservaties bewaren alleen het actor-type en een interne id.

## 11. Stoppen en resetten

```bash
docker compose down
```

> ⚠️ **`docker compose down -v` wist ook alle Docker-volumes.** Dat zijn
> de MariaDB-databases (accounts, organisaties, events, reservaties en
> auditlogs), Redis-data, S3-bestanden en het `node_modules`-volume.
> Dit is onomkeerbaar. Daarna zijn §3 en §4 opnieuw nodig.

```bash
docker compose down -v
```

## 12. Troubleshooting

| Symptoom | Oorzaak en oplossing |
|---|---|
| `409 event_not_on_sale` | Het event staat niet op `published` (draft, gepauzeerd, uitverkocht). Publiceer of hervat het via het portaal of `POST …/events/{id}/status`. |
| `409 sales_window_closed` | Het verkoopvenster van het event of het ticket type is gesloten. Pas `sales_starts_at`/`sales_ends_at` aan. |
| `403 sales_channel_not_allowed` | Het kanaal past niet bij de actor. Een API-key gebruikt `partner_api`; een lid met `tickets.sell` gebruikt `box_office`. |
| `403 insufficient_scope` met een API-key | De key mist `orders:create` (reserveren) of `events:read` (catalogus). Maak een nieuwe key (§7.3). |
| Veel `429 too_many_requests` | Rate limit voor reservaties (120 per minuut per actor). Wacht een minuut, of verhoog lokaal `TICKETOS_RATE_LIMIT_RESERVATIONS_PER_MINUTE` in `backend/.env` en voer `docker compose restart app` uit. |
| `LAST10` blijft op `available 0` | De burst-test heeft alles gereserveerd. Wacht 15 minuten, of controleer of de scheduler draait: `docker compose ps scheduler` en `docker compose logs scheduler`. |
| Concurrencytest faalt met `Too many connections` | Er zijn te weinig MariaDB-connecties of te weinig Docker-resources. `infra/docker/mariadb/conf.d/ticketos.cnf` zet `max_connections = 200`. Geef Docker Desktop meer CPU en geheugen en sluit andere stacks. |
| Concurrencytest erg traag op een Mac | Normaal bij weinig toegewezen CPU's. Geef Docker Desktop minstens 4 CPU's. |
| Tijden in de UI één uur verschoven | Is de tijdzone van het event juist (`Europe/Brussels`)? Tijden zonder offset worden in die zone gelezen. |
| `Class … not found` na een `git pull` | `docker compose exec app composer install`, daarna `docker compose restart app queue scheduler`. |
| Frontend toont het tabblad Events niet | `docker compose restart frontend`. Kijk in `docker compose logs frontend` of `npm ci` gelukt is. |
