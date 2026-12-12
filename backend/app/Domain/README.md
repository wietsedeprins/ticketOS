# Domain modules

TicketOS is a modular monolith (see `docs/adr/0001-modular-monolith.md`).
Each bounded context gets its own folder under `app/Domain/<Module>` with
its models, domain services, value objects, events and exceptions.
Application services/use-cases orchestrate modules; controllers only map
HTTP to use-cases.

| Module         | Status / sprint |
| -------------- | --------------- |
| Audit          | Sprint 0 — append-only `audit_logs`, `AuditLogger` |
| Identity       | Sprint 1 |
| Organizations  | Sprint 1 (tenancy) |
| Events         | Sprint 2 |
| Ticketing      | Sprint 2 |
| Inventory      | Sprint 2 |
| Orders         | Sprint 3 |
| Payments       | Sprint 3 |
| Customers      | Sprint 3 |
| Access         | Sprint 4 |
| Finance        | Sprint 5 |
| Platform       | Sprint 5 |
| Invoicing      | Sprint 5 |
| Marketing      | Sprint 6 |
| Integrations   | Sprint 6 |

Rules: modules talk to each other through application services or domain
events, never by reaching into another module's tables. Folders are only
created when a module gets real code.
