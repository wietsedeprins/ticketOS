# Domain modules

TicketOS is a modular monolith (see `docs/adr/0001-modular-monolith.md`).
Each bounded context gets its own folder under `app/Domain/<Module>` with
its models, domain services, value objects, events and exceptions.
Application services/use-cases orchestrate modules; controllers only map
HTTP to use-cases.

| Module         | Status / sprint |
| -------------- | --------------- |
| Audit          | Sprint 0 — append-only `audit_logs`, `AuditLogger` |
| Identity       | Sprint 1 — accounts, verification, password reset, MFA (TOTP), mobile tokens |
| Organizations  | Sprint 1 — organizations, memberships, invitations, member export |
| Authorization  | Sprint 1 — permission catalog, roles, least-privilege assignment |
| Tenancy        | Sprint 1 — request-scoped `TenantContext`, `BelongsToOrganization` scope |
| ApiCredentials | Sprint 1 — scoped, hashed API keys with rotation and revocation |
| SupportAccess  | Sprint 1 — audited platform support sessions |
| Events         | Sprint 2 — venues, events, translations, access zones, lifecycle state machine |
| Ticketing      | Sprint 2 — ticket types, price rules, sales channels, server-side price calculation |
| Inventory      | Sprint 2 — one shared inventory per ticket type, reservations, expiry (ADR-0012) |
| Orders         | Sprint 3 |
| Payments       | Sprint 3 |
| Customers      | Sprint 3 |
| Access         | Sprint 4 — access control and scanning (not RBAC: see Authorization) |
| Finance        | Sprint 5 |
| Platform       | Sprint 5 |
| Invoicing      | Sprint 5 |
| Marketing      | Sprint 2 — promotion codes with atomic usage limits; campaigns follow in Sprint 6 |
| Integrations   | Sprint 6 |

Rules: modules talk to each other through application services or domain
events, never by reaching into another module's tables. Folders are only
created when a module gets real code.
