# ADR-0008: Lokale ontwikkelomgeving met Docker Compose

- **Status:** Accepted
- **Datum:** 2026-12-12
- **Gerelateerd:** Architecture §2, §13; Sprint 0-opdracht

## Beslissing

- Eén `docker-compose.yml` in de repo-root: `nginx`, `app` (PHP-FPM 8.4),
  `queue`, `scheduler`, `mariadb` 11.4 LTS, `redis` 7.4, `mailpit`, `s3`
  (SeaweedFS) + `s3-init`, `frontend` (Node 22, drie Vite-servers).
  Ontwikkelaars hebben lokaal geen PHP, Node, MariaDB of Redis nodig; werkt
  op macOS Apple Silicon (alle images zijn multi-arch).
- **Alle images gepind op digest** (geen floating tags, Architecture §2).
  Updates via Dependabot-PR's.
- **PHP-basisimage:** `serversideup/php:8.4-fpm-alpine` — officiële PHP-
  image plus de extensies die Laravel nodig heeft (`pdo_mysql`, `redis`,
  `pcntl`, `opcache`, `zip`, `sodium`), geharde FPM-config en
  healthcheck-scripts. Zo hoeft de build geen pakketbronnen (apk/pecl) te
  bereiken. Ontbrekend: `intl` en `bcmath`; toevoegen met
  `install-php-extensions intl bcmath` in de Dockerfile zodra nodig
  (vermoedelijk Sprint 2/3 voor getalnotatie/valuta).
- Dockerfile-targets: `development` (code via bind mount; de `app`-
  container installeert `vendor/` en genereert `APP_KEY` bij eerste start)
  en `production` (zelfstandige image, `--no-dev`, geoptimaliseerde
  autoloader, OPcache aan).
- Host-poorten binden enkel op `127.0.0.1`. Local-only wachtwoorden staan
  in `docker-compose.yml` / `.env.example` en zijn nergens anders geldig.
- Frontend-`node_modules` leeft in een Docker-volume (Linux-binaries
  gescheiden van macOS); `npm ci` draait alleen bij gewijzigde lockfile.
- Migraties draaien nooit automatisch bij containerstart
  (`AUTORUN_ENABLED=false`); altijd expliciet.

## Gevolgen

- Linux-hosts zetten `HOST_UID`/`HOST_GID` in `.env` voor schrijfbare bind
  mounts; op macOS niet nodig.
- `docker compose down -v` wist databases, Redis, S3-data en
  `node_modules`-volume.
