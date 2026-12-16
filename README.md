# TicketOS

Commercieel multi-tenant SaaS-ticketingplatform voor organisatoren:
TicketOS-marktplaats, white-label organisatorwebshops, externe API/POS-
kanalen, mobiele toegangscontrole en een organisator- en platformportaal.

> **Status:** Sprint 0 — technische fundering. Er is nog geen
> ticketverkoop, betaling of login. Zie `docs/sprints/`.

## Repository

```text
apps/
  storefront/     Vue 3 + TS + Tailwind — marktplaats & organisatorwebshops
  organizer/      Vue 3 — organisatorportaal
  platform/       Vue 3 — platformconsole
  mobile/         Flutter — app voor bezoekers, scanners, medewerkers, organisatoren
packages/
  shared/         gedeelde API-client, DTO's, i18n (NL/FR/EN), UI-componenten
backend/          Laravel 13 / PHP 8.4 modular monolith (REST API /api/v1)
  openapi/v1.yaml OpenAPI 3.1-contract
infra/docker/     Dockerfiles en configuratie (PHP, Nginx, MariaDB, SeaweedFS, Node)
docs/             PRD, architectuur, database, API, ADR's, sprintrapporten
.github/workflows CI: backend, frontend, mobile, docker
docker-compose.yml
CLAUDE.md         bindende ontwikkelregels
```

## Snel starten (Docker, ook op Mac Apple Silicon)

Vereist: Docker Desktop of Docker Engine met Compose v2.20+.

```bash
cp backend/.env.example backend/.env
```

```bash
docker compose up -d --build --wait
```

```bash
docker compose exec app php artisan migrate
```

```bash
curl http://localhost:8080/api/v1/health/ready
```

Daarna:

- API: http://localhost:8080/api/v1/health
- Storefront: http://localhost:5173 · Organisator: http://localhost:5174 · Platform: http://localhost:5175
- Mailpit: http://localhost:8025

Tests:

```bash
docker compose exec app php artisan test
```

```bash
docker compose exec frontend npm run check
```

Volledige handleiding (vereisten, poorten, logs, reset, troubleshooting):
**[docs/LOCAL_DEVELOPMENT.md](docs/LOCAL_DEVELOPMENT.md)**.

> ⚠️ `docker compose down -v` wist alle lokale Docker-volumes: databases,
> Redis, S3-bestanden en `node_modules`.

## Documentatie

- [CLAUDE.md](CLAUDE.md) — ontwikkelregels (tenantisolatie, financiële integriteit, security)
- [docs/TICKETOS_PRD.md](docs/TICKETOS_PRD.md) · [Architectuur](docs/TICKETOS_ARCHITECTURE.md) · [Database](docs/TICKETOS_DATABASE.md) · [API](docs/TICKETOS_API.md)
- [docs/adr/](docs/adr/README.md) — architectuurbeslissingen
- [docs/sprints/](docs/sprints/) — sprintrapporten en testhandleidingen
- [CHANGELOG.md](CHANGELOG.md)

## Stack

PHP 8.4 · Laravel 13 · MariaDB 13.1 · Redis 8.12 · Nginx 1.31 · Vue 3.5 ·
TypeScript 6.0 · Tailwind CSS 4 · Vite 8 · Flutter 3.50 · Docker Compose ·
GitHub Actions · S3-compatibele opslag (SeaweedFS lokaal).
