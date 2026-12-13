# ADR-0002: Tenantstrategie — shared database, shared schema, `organization_id`

- **Status:** Accepted (baseline uit Architecture §5); implementatie in Sprint 1
- **Datum:** 2026-12-12
- **Gerelateerd:** CLAUDE.md §5 (KRITIEK), Database §1–2

## Context

Organisatoren zijn tenants. Een tenantlek is een release-blocker. Opties
zijn database-per-tenant, schema-per-tenant of gedeeld schema met
tenantkolom.

## Beslissing

- Gedeelde MariaDB-database en gedeeld schema; elke organisatorgebonden
  tabel heeft `organization_id` (FK naar `organizations`, index).
- Tenantcontext wordt **server-side** afgeleid uit de geauthenticeerde
  membership of de gevalideerde API-credential en in een `TenantContext`
  gezet door middleware. Een `organization_id` uit body, query of URL is
  nooit autorisatiebewijs.
- Policies controleren tenant- én eventrechten; Eloquent global scopes zijn
  defense-in-depth, nooit de enige laag. Mutaties hercontroleren ownership.
- Jobs en events dragen expliciete tenantcontext (via Laravel Context,
  zelfde mechanisme als de correlation ID, ADR-0007). Cache keys,
  storage-paden (`tenants/{organization_public_id}/...`) en exports zijn
  tenant-aware.
- Publieke marktplaatsdata alleen via expliciete publicatievelden.
- Elke nieuwe resource krijgt cross-tenant negatieve tests.
- Platformbeheer gebruikt aparte permissies en een gelogde supportmodus
  (`support_sessions`), geen bypass-endpoint.

## Sprint 0

Nog geen tenantmodel. `audit_logs.organization_id` bestaat al (nullable,
geïndexeerd); de foreign key wordt toegevoegd in de Sprint 1-migratie die
`organizations` aanmaakt.

## Alternatieven

| Optie | Voordelen | Nadelen |
| --- | --- | --- |
| Database per tenant | sterkste isolatie | migraties × N, cross-tenant marktplaats en rapportering moeilijk, duur |
| Schema per tenant | goede isolatie | MariaDB kent geen echte schema's naast databases; zelfde nadelen |

## Gevolgen

- Isolatie hangt af van code-discipline → verplichte tests, code review en
  later eventueel statische checks op queries zonder tenantscope.
