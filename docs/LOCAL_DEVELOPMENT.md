# TicketOS — Lokale ontwikkelomgeving (Docker)

Deze handleiding is de blijvende referentie. Per sprint staan de
sprintspecifieke controles in `docs/sprints/SPRINT_<N>_LOCAL_TESTING.md`.

## 1. Vereisten

| Wat | Versie | Opmerking |
| --- | --- | --- |
| Docker Desktop (macOS Apple Silicon/Intel) of Docker Engine (Linux) | Engine 25+ met Compose v2.20+ | `docker compose version` |
| Git | 2.40+ | |
| Vrije poorten op 127.0.0.1 | 8080, 5173–5175, 8025, 8333, 33060, 63790 | aanpasbaar in `.env` |
| Schijfruimte | ± 5 GB | images + volumes |
| Docker Desktop-geheugen | minstens 4 GB | Settings → Resources |

Je hebt **geen** lokale PHP, Composer, Node, MariaDB of Redis nodig.
Optioneel voor de mobiele app: Flutter 3.50.x (zie §9).

## 2. Clone en configuratie

```bash
git clone git@github.com:wietsedeprins/ticketOS.git
```

```bash
cd ticketOS
```

```bash
cp backend/.env.example backend/.env
```

Optioneel (alleen om poorten te wijzigen, of op **Linux** voor
bestandsrechten):

```bash
cp .env.example .env
```

Op Linux zet je in `.env` `HOST_UID` en `HOST_GID` op de uitvoer van
`id -u` en `id -g`. Op macOS is dat niet nodig.

`backend/.env` bevat enkel local-only waarden. Commit dit bestand nooit
(het staat in `.gitignore`).

## 3. Bouwen en starten

```bash
docker compose config --quiet
```

```bash
docker compose build
```

```bash
docker compose up -d --wait
```

De eerste start duurt langer: de `app`-container installeert de
PHP-dependencies (`composer install`) en genereert `APP_KEY` in
`backend/.env`; de `frontend`-container draait `npm ci`. `--wait` keert
pas terug als alle healthchecks groen zijn.

```bash
docker compose ps
```

Alle services moeten `healthy` zijn; `s3-init` staat op `Exited (0)` (maakt
eenmalig de bucket aan).

## 4. Database: migraties en seeddata

```bash
docker compose exec app php artisan migrate
```

```bash
docker compose exec app php artisan db:seed
```

Sprint 0 bevat nog geen gebruikers of organisaties; de seeder is leeg (en
weigert in productie). Testaccounts komen vanaf Sprint 1.

## 5. URL's en diensten

| Dienst | URL | Opmerking |
| --- | --- | --- |
| API (via Nginx) | http://localhost:8080/api/v1 | JSON |
| Liveness | http://localhost:8080/api/v1/health | |
| Readiness | http://localhost:8080/api/v1/health/ready | DB, Redis, S3 |
| Storefront | http://localhost:5173 | Vite dev server |
| Organisatorportaal | http://localhost:5174 | Vite dev server |
| Platformconsole | http://localhost:5175 | Vite dev server |
| Mailpit (vangt alle mail) | http://localhost:8025 | SMTP intern `mailpit:1025` |
| S3 (SeaweedFS) | http://localhost:8333 | bucket `ticketos-local`, key `ticketos-local` / `ticketos-local-secret` |
| MariaDB | `127.0.0.1:33060` | db `ticketos`, user `ticketos` / `ticketos-local-only` |
| Redis | `127.0.0.1:63790` | geen wachtwoord (lokaal) |

**Testaccounts:** geen in Sprint 0 (geen login). Alle wachtwoorden
hierboven zijn uitsluitend lokaal geldig.

## 6. Tests

Backend (PHPUnit tegen MariaDB-database `ticketos_testing` en Redis):

```bash
docker compose exec app php artisan test
```

Codestijl (Pint):

```bash
docker compose exec app ./vendor/bin/pint --test
```

Queue end-to-end (worker verwerkt een probe-job, correlation ID moet
meereizen):

```bash
docker compose exec app php artisan ticketos:queue-smoke
```

Frontend (lint, typecheck, unit tests, productiebuild) in de container:

```bash
docker compose exec frontend npm run check
```

Alleen de productiebuild:

```bash
docker compose exec frontend npm run build
```

## 7. Logs

```bash
docker compose logs --tail=200
```

```bash
docker compose logs -f app queue scheduler
```

Applicatielogs zijn JSON (één object per regel) met `correlation_id`.
Zoek alle regels van één request:

```bash
docker compose logs --no-log-prefix app queue nginx | grep '<correlation-id>'
```

## 8. Stoppen en resetten

Stoppen (data blijft bewaard):

```bash
docker compose down
```

> ⚠️ **Let op:** het volgende commando wist **alle Docker-volumes** van dit
> project: de MariaDB-databases (`ticketos` en `ticketos_testing`),
> Redis-data, S3-bestanden en het `node_modules`-volume. Dit is
> onomkeerbaar.

```bash
docker compose down -v
```

Alleen de database opnieuw opbouwen (wist alle tabellen in `ticketos`):

```bash
docker compose exec app php artisan migrate:fresh
```

Images opnieuw bouwen na Dockerfile-wijziging:

```bash
docker compose build --no-cache app
```

## 9. Mobiele app (optioneel, buiten Docker)

Flutter draait niet in Docker (simulators/emulators hebben de host nodig).
Installeer Flutter 3.50.x stable, dan:

```bash
cd apps/mobile
```

```bash
flutter pub get
```

```bash
flutter analyze
```

```bash
flutter test
```

Starten tegen de lokale API (iOS-simulator gebruikt `localhost`, Android-
emulator `10.0.2.2`):

```bash
flutter run --dart-define=TICKETOS_API_BASE_URL=http://localhost:8080/api/v1
```

## 10. Troubleshooting

| Symptoom | Oorzaak / oplossing |
| --- | --- |
| `port is already allocated` | Poort bezet: zet een andere waarde in `.env` (bv. `APP_PORT=8081`) en herstart. |
| `app` blijft `starting` | Eerste `composer install` loopt nog: `docker compose logs -f app`. |
| `backend/.env is missing` in de logs | `cp backend/.env.example backend/.env` en `docker compose up -d`. |
| `Permission denied` op `storage/` (Linux) | `HOST_UID`/`HOST_GID` in `.env` zetten, dan `docker compose build app` en `docker compose up -d`. |
| Readiness `storage: fail` | `s3` of `s3-init` niet gezond: `docker compose logs s3 s3-init`; `docker compose up -d s3-init`. |
| Tests: `Refusing to run tests against non-test database` | Beveiliging: tests draaien enkel op `ticketos_testing`. Bestaat die niet (oud volume van vóór Sprint 0)? `docker compose exec mariadb mariadb -uroot -pticketos-root-local-only -e "CREATE DATABASE IF NOT EXISTS ticketos_testing; GRANT ALL ON ticketos_testing.* TO 'ticketos'@'%';"` |
| Frontend toont "API niet bereikbaar" | Controleer `curl http://localhost:8080/api/v1/health`; de Vite-proxy stuurt `/api` naar `nginx`. |
| `exec format error` / native module-fouten in frontend | `node_modules`-volume bevat verkeerde binaries: `docker compose down`, `docker volume rm ticketos_frontend-node-modules`, `docker compose up -d`. |
| Apple Silicon: trage builds | Docker Desktop → Settings → General: "Use Virtualization framework" + VirtioFS aan. Alle images zijn native arm64. |
