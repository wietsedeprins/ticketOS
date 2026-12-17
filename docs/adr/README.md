# Architecture Decision Records

Beslissingen die de architectuur, contracten of werkwijze vastleggen.
Nieuwe ADR: kopieer `0000-template.md`, neem het volgende nummer, status
`Proposed`. Een ADR wordt `Accepted` na akkoord van de producteigenaar.
Fundamentele keuzes uit `docs/TICKETOS_ARCHITECTURE.md` §17 worden nooit
stilzwijgend gemaakt, maar via een ADR.

| ADR | Titel | Status |
| --- | ----- | ------ |
| [0001](0001-modular-monolith.md) | Modular monolith in Laravel | Accepted (baseline) |
| [0002](0002-tenancy-strategy.md) | Tenantstrategie: shared schema + `organization_id` | Accepted (baseline), uitgewerkt in Sprint 1 (ADR-0011) |
| [0003](0003-api-conventions.md) | REST API: versionering, envelopes, foutcodes, correlation ID | Accepted |
| [0004](0004-authentication.md) | Authenticatie gebruikers, mobiel en integraties | Accepted (2026-12-13) — Sanctum, geen SSO bij lancering |
| [0005](0005-queues-and-scheduling.md) | Queues en scheduler op Redis | Accepted |
| [0006](0006-object-storage.md) | S3-compatibele objectopslag | Accepted (provider open) |
| [0007](0007-logging-and-observability.md) | Gestructureerde logs, correlation ID, health probes | Accepted |
| [0008](0008-local-environment.md) | Lokale omgeving: Docker Compose | Accepted |
| [0009](0009-frontend-workspace.md) | Frontend: npm workspaces met drie apps + shared | Accepted |
| [0010](0010-tests-on-mariadb.md) | Backendtests draaien op MariaDB | Accepted |
| [0011](0011-identity-rbac-and-support-mode.md) | Uitwerking identity, RBAC, API-keys en supportmodus (Sprint 1) | Proposed — wacht op goedkeuring |
| [0012](0012-catalog-and-inventory-engine.md) | Eventcatalogus en centrale voorraad-/reservatie-engine (Sprint 2) | Accepted (2026-12-16) |
| [0013](0013-storefront-checkout-and-payments.md) | Storefront, checkout, betalingen en ticketuitgifte (Sprint 3) | Proposed — wacht op goedkeuring |
