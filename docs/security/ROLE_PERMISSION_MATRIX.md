# Rol- en rechtenmatrix (Sprint 1)

Bron van waarheid: `backend/app/Domain/Authorization/PermissionCatalog.php`.
De tabellen hieronder zijn uit die catalogus **gegenereerd** (niet
overgetypt). `php artisan ticketos:access-sync` synchroniseert de catalogus
idempotent naar de tabellen `permissions`, `roles` en `role_permissions`.
De unit-test `tests/Unit/Authorization/PermissionCatalogTest.php` bewaakt de
structurele regels, de feature-test
`tests/Feature/Organizations/RoleBoundariesTest.php` dwingt de matrix
end-to-end af via de API.

## 1. Principes

- **Code controleert permissions, nooit rolnamen.** Enige uitzondering: de
  owner-rolsleutel (`config('ticketos.organizations.owner_role')`) voor de
  laatste-owner-bescherming.
- **Rolsjablonen** (`organization_id = NULL`, `is_system = true`) zijn
  read-only. Organisaties kunnen **eigen rollen** maken met een subset van
  de catalogus.
- **Least privilege bij toekennen.** Een actor kan alleen rollen toekennen,
  verwijderen of rollen maken met permissions die hij zelf heeft. Hij kan
  ook alleen leden beheren van wie hij alle permissions zelf heeft.
  Overtreding: `403 privilege_escalation`.
- **Soort lidmaatschap.** `staff`, `partner` en `external_seller`.
  Permissions met ¹ (*staff-only*) worden voor `partner` en
  `external_seller` nooit effectief: niet bij toekenning
  (`422 role_not_allowed_for_kind`), en ook niet als een gemengde eigen rol
  toch rechtstreeks in de database zou zijn gekoppeld. De
  `PermissionResolver` filtert ze bij elke request.
- **Eventscope.** Permissions met ² kunnen via `membership_roles.event_id`
  tot één event worden beperkt. De kolom is er vanaf Sprint 1; de
  foreign key naar `events` en de UI volgen in Sprint 2.
- **Laatste owner.** De laatste actieve owner kan zijn owner-rol niet
  verliezen en niet worden geschorst of verwijderd (`409 last_owner`). Dit
  wordt afgedwongen onder een row lock op de organisatie.
- **Eigen lidmaatschap.** Leden kunnen hun eigen status niet wijzigen
  (`409 cannot_change_own_membership`).

## 2. Organisatierollen

| Permission | `organization_owner` | `organization_admin` | `event_manager` | `finance_manager` | `marketing_manager` | `ticket_seller` | `access_supervisor` | `scanner` | `external_partner` |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| `organization.view` | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |
| `organization.update` ¹ | ✓ | ✓ | · | · | · | · | · | · | · |
| `organization.manage_security` ¹ | ✓ | ✓ | · | · | · | · | · | · | · |
| `organization.close` ¹ | ✓ | · | · | · | · | · | · | · | · |
| `members.view` ¹ | ✓ | ✓ | · | · | · | · | · | · | · |
| `members.invite` ¹ | ✓ | ✓ | · | · | · | · | · | · | · |
| `members.manage` ¹ | ✓ | ✓ | · | · | · | · | · | · | · |
| `members.assign_roles` ¹ | ✓ | ✓ | · | · | · | · | · | · | · |
| `roles.view` | ✓ | ✓ | ✓ | · | · | · | · | · | · |
| `roles.manage` ¹ | ✓ | ✓ | · | · | · | · | · | · | · |
| `api_credentials.view` ¹ | ✓ | ✓ | · | · | · | · | · | · | · |
| `api_credentials.manage` ¹ | ✓ | ✓ | · | · | · | · | · | · | · |
| `audit.view` ¹ | ✓ | ✓ | · | · | · | · | · | · | · |
| `data.export` ¹ | ✓ | ✓ | · | ✓ | · | · | · | · | · |
| `events.view` ² | ✓ | ✓ | ✓ | · | ✓ | ✓ | ✓ | ✓ | ✓ |
| `events.manage` ¹ ² | ✓ | ✓ | ✓ | · | · | · | · | · | · |
| `tickets.sell` ² | ✓ | ✓ | ✓ | · | · | ✓ | · | · | ✓ |
| `orders.view` ² | ✓ | ✓ | ✓ | ✓ | · | ✓ | · | · | · |
| `orders.manage` ¹ ² | ✓ | ✓ | · | ✓ | · | · | · | · | · |
| `finance.view` ¹ | ✓ | ✓ | · | ✓ | · | · | · | · | · |
| `finance.manage` ¹ | ✓ | ✓ | · | ✓ | · | · | · | · | · |
| `marketing.manage` ¹ | ✓ | ✓ | · | · | ✓ | · | · | · | · |
| `access.scan` ² | ✓ | ✓ | · | · | · | · | ✓ | ✓ | · |
| `access.supervise` ² | ✓ | ✓ | ✓ | · | · | · | ✓ | · | · |
| `reports.view` ² | ✓ | ✓ | ✓ | ✓ | ✓ | · | · | · | ✓ |

¹ staff-only: nooit effectief voor partners of externe verkopers.
² event-scopable: kan per event worden toegekend (vanaf Sprint 2).

Rollen in Sprint 1 die de API kan afdwingen: organisatie, leden,
uitnodigingen, rollen, API-keys, audit en export.

Vanaf Sprint 2 (ADR-0012) dwingt de API ook deze permissions af:

| Permission | Wat het toelaat |
| --- | --- |
| `events.view` | venues, events, zones, ticket types, prijsregels, verkoopkanalen en beschikbaarheid lezen |
| `events.manage` | die objecten aanmaken en wijzigen, publiceren en de eventstatus wijzigen |
| `tickets.sell` | reserveren via een kassakanaal (`pos`) en de eigen reservaties zien en vrijgeven |
| `orders.view` / `orders.manage` | alle reservaties van een event zien / vrijgeven |
| `marketing.manage` | promoties beheren |
| `organization.update` | verkoopkanalen aanmaken en wijzigen |

- Wie een event-gebonden permission heeft (²), krijgt via
  `membership_roles.event_id` alleen toegang tot dat event.
- Lijsten van events filteren daarop.
- Een API om zulke rollen toe te kennen volgt later.
- API-keys gebruiken scopes in plaats van permissions:
  - `events:read` en `events:write` voor de catalogus;
  - `orders:create` en `orders:read` voor reservaties, alleen via een
    `partner_api`-kanaal;
  - een API-key ziet alleen de eigen reservaties.
- Permissions voor finance, access en reports bestaan in de catalogus;
  hun endpoints volgen in latere sprints.

Vanaf Sprint 3 (ADR-0013) dwingt de API ook deze permissions af:

| Permission | Wat het toelaat |
| --- | --- |
| `orders.view` (ook event-scoped) | orders, orderregels, betalingen, refunds, tickets en historiek lezen |
| `orders.manage` | een onbetaalde order annuleren, de bevestigingsmail opnieuw sturen |
| `orders.manage` **en** `finance.manage` | een betaalde order annuleren (= volledige refund) |
| `finance.manage` | refunds aanvragen (volledig, per ticket, deelbedrag), mislukte refunds opnieuw proberen, betaalroute/btw/kosten instellen, een sandbox-betaalaccount aanmaken |
| `finance.view` | betaalroute, btw-/kosteninstellingen en betaalaccounts lezen (nooit secrets) |
| `organization.view` | branding en eigen domeinen lezen |
| `organization.update` | branding wijzigen, eigen domeinen toevoegen, verifiëren en verwijderen |

- Supportsessies (`config/ticketos.php` → `support.permissions`)
  krijgen in deze release **geen** `orders.*`- of `finance.*`-rechten:
  platformsupport ziet geen klant- en ordergegevens en kan geen refunds
  starten. Een support-workflow voor orders vraagt een aparte beslissing
  (minimale gegevens, audit).
- API-keys: alleen `orders:read` (orderlijst en -detail). Refunds,
  annulering en instellingen zijn nooit met een API-key bereikbaar.
- De publieke storefront heeft geen rollen: een koper ziet alleen de
  eigen order met het order-access-token.
- De frontend verbergt acties zonder recht; de backend blijft
  autoritatief (`RefundAndCancelTest::test_permissions_for_refund_and_cancel`).

## 3. Platformrollen

Platformrollen worden toegekend via `user_platform_roles`, met het
commando `php artisan ticketos:platform-role {email} {role} --reason=…`
(geauditeerd). Alle platformroutes vereisen bovendien een **actieve MFA**
(`403 mfa_enrollment_required`).

| Permission | `platform_superadmin` | `support_agent` | `finance_operations` | `risk_operator` | `technical_operator` |
|---|:-:|:-:|:-:|:-:|:-:|
| `platform.organizations.view` | ✓ | ✓ | ✓ | ✓ | ✓ |
| `platform.organizations.manage` | ✓ | · | · | · | · |
| `platform.users.view` | ✓ | ✓ | · | ✓ | · |
| `platform.users.manage` | ✓ | · | · | ✓ | · |
| `platform.roles.manage` | ✓ | · | · | · | · |
| `platform.audit.view` | ✓ | ✓ | ✓ | ✓ | · |
| `platform.support.read` | ✓ | ✓ | · | · | · |
| `platform.support.write` | ✓ | ✓ | · | · | · |
| `platform.finance.view` | ✓ | · | ✓ | · | · |
| `platform.risk.manage` | ✓ | · | · | ✓ | · |
| `platform.technical.view` | ✓ | · | · | · | ✓ |


Een platformrol geeft **geen** toegang tot organisatiedata. Daarvoor is
altijd een actieve supportsessie nodig (§4).

## 4. Supportmodus

| Niveau | Vereiste platformpermission | Effectieve organisatiepermissions |
|---|---|---|
| `read_only` | `platform.support.read` | `organization.view`, `events.view`, `members.view`, `roles.view`, `api_credentials.view`, `audit.view` |
| `read_write` | `platform.support.write` | idem + `organization.update`, `members.invite`, `members.manage`, `members.assign_roles`, `events.manage` |

Support kan geen reservaties maken of vrijgeven: een supportsessie telt
niet als eigen verkoper, en `orders.*`/`tickets.sell` zitten niet in de
supportset.

In geen enkel niveau: finance, API-keys aanmaken of intrekken, exports,
`organization.close` of `organization.manage_security`. De lijst staat in
`config/ticketos.php` (`support.permissions`). De least-privilege-regel
geldt ook hier: een supportoperator kan bijvoorbeeld geen owner-rol
toekennen.

## 5. API-scopes (integraties)

API-keys zijn organisatiegebonden en hebben expliciete scopes
(`App\Domain\ApiCredentials\ApiScope`):

`organization:read`, `events:read`, `events:write`, `tickets:read`,
`tickets:write`, `orders:read`, `orders:create`, `payments:read`,
`access:validate`, `access:sync`, `customers:read`, `customers:write`,
`reports:read`, `webhooks:manage`.

**Default deny:** een API-key heeft alleen toegang tot routes die
expliciet een `scope:`-middleware declareren. In Sprint 1 zijn dat
`GET /organizations/{id}` (`organization:read`) en
`GET /integration/whoami`. Beheerroutes (leden, rollen, API-keys, audit,
exports) zijn nooit met een API-key bereikbaar (`403 insufficient_scope`).

## 6. Permissionbeschrijvingen

- `organization.view` — View the organization profile
- `organization.update` — Edit organization profile and billing details
- `organization.manage_security` — Change organization security settings (e.g. enforce MFA)
- `organization.close` — Close the organization
- `members.view` — View members and invitations
- `members.invite` — Invite new members
- `members.manage` — Suspend, reactivate and revoke members; revoke invitations
- `members.assign_roles` — Assign roles to members
- `roles.view` — View roles and permissions
- `roles.manage` — Create, edit and delete custom roles
- `api_credentials.view` — View API credentials (never their secrets)
- `api_credentials.manage` — Create, rotate and revoke API credentials
- `audit.view` — View the organization audit log
- `data.export` — Request and download data exports
- `events.view` — View events
- `events.manage` — Create and edit events and ticket types
- `tickets.sell` — Sell tickets (box office / external sales)
- `orders.view` — View orders
- `orders.manage` — Cancel and change orders
- `finance.view` — View financial reports and payouts
- `finance.manage` — Start refunds and manage finance settings
- `marketing.manage` — Manage promotions and marketing
- `access.scan` — Scan tickets at an entrance
- `access.supervise` — Supervise access control, devices and conflicts
- `reports.view` — View sales and attendance reports
- `platform.organizations.view` — View all organizations
- `platform.organizations.manage` — Activate, suspend and close organizations
- `platform.users.view` — View platform users
- `platform.users.manage` — Block and unblock users
- `platform.roles.manage` — Grant and revoke platform roles
- `platform.audit.view` — View the platform-wide audit log
- `platform.support.read` — Start read-only support sessions
- `platform.support.write` — Start read-write support sessions
- `platform.finance.view` — View platform finance
- `platform.risk.manage` — Handle risk and fraud cases
- `platform.technical.view` — View technical operations data
