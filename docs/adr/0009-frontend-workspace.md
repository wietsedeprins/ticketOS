# ADR-0009: Frontend als npm workspaces — drie apps + shared package

- **Status:** Accepted
- **Datum:** 2026-12-12
- **Gerelateerd:** Architecture §11 en §16; CLAUDE.md §15

## Context

Architecture §16 plaatst `apps/storefront`, `apps/organizer` en
`apps/platform` als aparte mappen; §11 noemt daarnaast een `shared`-laag
(design system, API-client, auth, i18n). De storefront moet later op
white-label domeinen van organisatoren draaien, los van het portaal en de
platformconsole.

## Beslissing

- npm workspaces in de repo-root (`package.json`, één `package-lock.json`):
  `apps/storefront`, `apps/organizer`, `apps/platform`, `packages/shared`.
- `@ticketos/shared` levert typed API-client (correlation ID,
  foutmapping naar `ApiError`, Idempotency-Key-ondersteuning), DTO-types
  conform OpenAPI, i18n (NL/FR/EN, NL standaard) en basiscomponenten.
  `packages/` is een toevoeging aan de boom uit §16.
- Vue 3 (Composition API) + TypeScript strict + Tailwind CSS 4 + Vite 8,
  Vitest + Vue Test Utils, ESLint (flat config, `no-explicit-any` = error).
- TypeScript 6.0 (niet 7.0): typescript-eslint ondersteunt 7.x nog niet.
- Elke app heeft een eigen build en kan apart gedeployed worden.

## Alternatieven

Eén SPA met drie route-areas: minder boilerplate, maar storefront en
beheerconsoles zouden één bundle, één deploy en één securityperimeter
delen. Verworpen.
