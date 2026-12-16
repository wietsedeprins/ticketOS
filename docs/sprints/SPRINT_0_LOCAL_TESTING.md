# Sprint 0 — Lokale testhandleiding

Doel: op je eigen machine (Mac Apple Silicon, Intel-Mac of Linux) aantonen
dat de Sprint 0-fundering werkt, uitsluitend via Docker. Algemene uitleg,
poorten en troubleshooting: [`docs/LOCAL_DEVELOPMENT.md`](../LOCAL_DEVELOPMENT.md).

## 0. Vereisten

- Docker Desktop (of Docker Engine) met Compose v2.20+ → `docker compose version`
- Git, ± 5 GB vrije schijf, poorten 8080, 5173–5175, 8025, 8333, 33060 en 63790 vrij
- Geen lokale PHP/Node/MariaDB/Redis nodig

## 1. Fresh clone

```bash
git clone https://github.com/wietsedeprins/ticketOS.git ticketos-sprint0
```

```bash
cd ticketos-sprint0
```

```bash
git checkout claude/zealous-cerf-2dbawz
```

(Na merge: gewoon `main`.)

## 2. Configuratie

```bash
cp backend/.env.example backend/.env
```

Alleen op Linux (bestandsrechten):

```bash
cp .env.example .env && sed -i "s/^HOST_UID=.*/HOST_UID=$(id -u)/; s/^HOST_GID=.*/HOST_GID=$(id -g)/" .env
```

## 3. Compose valideren, bouwen, starten

```bash
docker compose config --quiet && echo "compose OK"
```

```bash
docker compose build
```

```bash
docker compose up -d --wait
```

Verwacht: commando eindigt zonder fout. Eerste start: 1–5 minuten
(composer install + npm ci).

```bash
docker compose ps
```

Verwacht: `app`, `queue`, `scheduler`, `nginx`, `mariadb`, `redis`,
`mailpit`, `s3`, `frontend` → `Up … (healthy)`; `s3-init` → `Exited (0)`.

`backend/.env` bevat nu een `APP_KEY=base64:…` (automatisch gegenereerd):

```bash
grep -c '^APP_KEY=base64:' backend/.env
```

Verwacht: `1`.

## 4. Migraties op lege database

```bash
docker compose exec app php artisan migrate
```

Verwacht: 14 migraties `DONE` met de huidige branch. Dat zijn de 4 van
Sprint 0 (`users`, `cache`, `jobs`, `audit_logs`), 7 van Sprint 1
(`2026_12_14_*`) en 3 van Sprint 2 (`2026_12_16_*`).

Rollback en opnieuw (bewijst dat `down()` werkt):

```bash
docker compose exec app php artisan migrate:rollback
```

```bash
docker compose exec app php artisan migrate
```

## 5. Health endpoints

```bash
curl -i http://localhost:8080/api/v1/health
```

Verwacht: `HTTP/1.1 200`, headers `X-Correlation-ID` en `Content-Language`,
body `{"data":{"status":"ok",…},"meta":{"correlation_id":…}}`.

```bash
curl -s http://localhost:8080/api/v1/health/ready
```

Verwacht: `"status":"ok"` met `database`, `redis` en `storage` op `"ok"`.

Readiness bij uitval van een kritieke dienst (MariaDB):

```bash
docker compose stop mariadb
```

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://localhost:8080/api/v1/health/ready
```

Verwacht: `503` (body toont `database: fail` zonder hostnamen of
foutmeldingen). Herstel:

```bash
docker compose start mariadb
```

## 6. Foutformaat, correlation ID en taal

```bash
curl -s -H 'Accept-Language: fr' -H 'X-Correlation-ID: mijn-test-0001' http://localhost:8080/api/v1/bestaat-niet
```

Verwacht: `{"error":{"code":"not_found","message":"La ressource demandée n'a pas été trouvée.","details":{},"correlation_id":"mijn-test-0001"}}`.

Zelfde ID in de JSON-logs van Nginx:

```bash
docker compose logs --no-log-prefix nginx | grep mijn-test-0001
```

## 7. MariaDB en Redis bereikbaar

```bash
docker compose exec mariadb mariadb -uticketos -pticketos-local-only -e "SELECT VERSION(); SHOW DATABASES;"
```

Verwacht: `13.1.x-MariaDB`, databases `ticketos` en `ticketos_testing`.
Sprint 0 gebruikte 11.4; een bestaand volume upgradet zichzelf
automatisch (`MARIADB_AUTO_UPGRADE=1`).

```bash
docker compose exec redis redis-cli ping
```

Verwacht: `PONG`.

## 8. Queue worker, scheduler, mail en S3

```bash
docker compose exec app php artisan ticketos:queue-smoke
```

Verwacht: `Queue OK: processed at … with matching correlation ID.`

```bash
docker compose logs --tail=20 scheduler
```

Verwacht: elke minuut `Running ['artisan' ticketos:scheduler-heartbeat] … DONE`.

Testmail en S3-bestand:

```bash
docker compose exec app php artisan tinker --execute="Mail::raw('Sprint 0', fn(\$m) => \$m->to('smoke@example.test')->subject('TicketOS smoke')); Storage::disk('s3')->put('smoke/hello.txt','ok'); echo Storage::disk('s3')->get('smoke/hello.txt');"
```

Verwacht: `ok`; de mail staat in Mailpit op http://localhost:8025.

## 9. Audit-log is append-only

```bash
docker compose exec mariadb mariadb -uticketos -pticketos-local-only ticketos -e "INSERT INTO audit_logs (public_id, actor_type, action) VALUES ('01JTESTAUDIT0000000000000A','system','manual.test'); UPDATE audit_logs SET action='x';"
```

Verwacht: `ERROR 1644 (45000): audit_logs is append-only: UPDATE is not allowed`.

## 10. Geautomatiseerde tests

Backend (met de huidige branch 275+ tests; Sprint 0 alleen had er 58;
MariaDB `ticketos_testing` + Redis):

```bash
docker compose exec app php artisan test
```

```bash
docker compose exec app ./vendor/bin/pint --test
```

Frontend (ESLint, vue-tsc, Vitest, productiebuild van de drie apps):

```bash
docker compose exec frontend npm run check
```

Mobiel (vereist lokale Flutter 3.50.x, buiten Docker):

```bash
cd apps/mobile && flutter pub get && flutter analyze && flutter test
```

## 11. Frontends in de browser

- http://localhost:5173 (storefront), http://localhost:5174 (organisator), http://localhost:5175 (platform)
- Verwacht op de **storefront**: titel van de app, kaart "Systeemstatus"
  met "API is operationeel" en "API-versie v1"; taalkeuze NL/FR/EN werkt.
- Sinds Sprint 1 tonen het **organisatorportaal** en de
  **platformconsole** een aanmeldpagina in plaats van de statuskaart.
  Accounts: zie `SPRINT_1_LOCAL_TESTING.md` §5.
- Stop de API (`docker compose stop nginx`), herlaad: foutmelding
  "De API is momenteel niet bereikbaar" met knop "Opnieuw proberen".
  Herstel met `docker compose start nginx`.

## 12. Logs

```bash
docker compose logs --tail=200
```

## 13. Stoppen en opruimen

```bash
docker compose down
```

> ⚠️ `docker compose down -v` wist ook alle volumes: MariaDB-databases,
> Redis-data, S3-bestanden en het `node_modules`-volume. Onomkeerbaar.

```bash
docker compose down -v
```

## Testaccounts

Sprint 0 bevatte nog geen login. Vanaf Sprint 1: zie
`SPRINT_1_LOCAL_TESTING.md` §5. Lokale servicecredentials staan in
`docs/LOCAL_DEVELOPMENT.md` §5 en zijn uitsluitend lokaal geldig.
