# ADR-0001: Modular monolith in Laravel

- **Status:** Accepted (baseline uit `TICKETOS_ARCHITECTURE.md` §1, §4)
- **Datum:** 2026-12-12
- **Gerelateerd:** CLAUDE.md §4, Architecture §4 en §16

## Context

TicketOS moet bij de start 10–100 organisatoren bedienen met één
consistente voorraad over alle kanalen, strikte tenantisolatie en
financiële integriteit. Het team is klein; microservices zouden
gedistribueerde transacties introduceren precies waar we atomiciteit nodig
hebben (voorraad, orders, ledger).

## Beslissing

- Eén Laravel-applicatie (`backend/`), één deployment, één MariaDB-database.
- Domeinmodules onder `app/Domain/<Module>` (Identity, Organizations,
  Events, Ticketing, Inventory, Orders, Payments, Finance, Access,
  Customers, Marketing, Invoicing, Integrations, Platform, Audit).
- Use-cases/application services orkestreren; controllers vertalen alleen
  HTTP ↔ use-case. Modules lezen geen tabellen van andere modules
  rechtstreeks maar gaan via services of domain events.
- Technische adapters (PSP, storage, health) onder `app/Infrastructure`.
- Asynchroon werk via queued jobs/events (ADR-0005).
- Geen gedeelde database met EventOS of horecaPOS; integratie via API en
  webhooks.

Sprint 0 levert de eerste module (`Audit`) en de infrastructuurlaag
(`Infrastructure/Health`); mappen voor andere modules worden pas
aangemaakt wanneer er echte code is (zie `backend/app/Domain/README.md`).

## Alternatieven

| Optie | Voordelen | Nadelen |
| --- | --- | --- |
| Microservices | onafhankelijke schaal/deploy | gedistribueerde transacties voor voorraad/ledger, veel ops-overhead |
| Laravel-packages per module | harde grenzen | overhead in versiebeheer en tooling, te vroeg |

## Gevolgen

- Eenvoudige transacties en lokale ontwikkeling.
- Discipline nodig om modulegrenzen te bewaken; overweeg in een latere
  sprint architectuurtests (bv. Pest arch / deptrac) zodra er meerdere
  modules zijn.
- Opsplitsen kan later langs de modulegrenzen, enkel met ADR.
