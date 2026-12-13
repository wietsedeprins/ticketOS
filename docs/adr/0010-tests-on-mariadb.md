# ADR-0010: Backendtests draaien op MariaDB, niet op SQLite

- **Status:** Accepted
- **Datum:** 2026-12-12
- **Gerelateerd:** CLAUDE.md §6 en §12

## Context

Laravel test standaard tegen SQLite in-memory. Voor TicketOS zijn net de
MariaDB-specifieke eigenschappen essentieel: row locks (`SELECT … FOR
UPDATE`), isolatieniveaus, unieke constraints onder concurrency en
triggers (append-only audit). SQLite zou daar vals vertrouwen geven.

## Beslissing

- `phpunit.xml` forceert `DB_CONNECTION=mariadb` en
  `DB_DATABASE=ticketos_testing` (met `force="true"`, zodat container-env
  de ontwikkeldatabase nooit lekt naar tests).
- `Tests\TestCase` weigert te draaien op een database die niet op
  `_testing` eindigt.
- De MariaDB-container maakt `ticketos_testing` aan bij eerste initialisatie
  (`infra/docker/mariadb/init`); CI maakt ze expliciet aan.
- Redis-tests gebruiken prefix `ticketos_testing_`.

## Gevolgen

Tests vereisen draaiende MariaDB en Redis (Docker lokaal, services in CI).
Concurrency-tests (Sprint 2+) kunnen echte parallelle connecties gebruiken.
