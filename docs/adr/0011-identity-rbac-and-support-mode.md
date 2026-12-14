# ADR-0011: Uitwerking identity, RBAC, API-keys en supportmodus (Sprint 1)

- **Status:** Proposed — ter goedkeuring door de producteigenaar
- **Datum:** 2026-12-14
- **Beslissers:** producteigenaar (goedkeuring), engineering (voorstel)
- **Gerelateerd:** ADR-0002 (tenancy), ADR-0004 (Sanctum, geen SSO),
  Database §2 en §13, API §2, CLAUDE.md §5 en §10,
  `docs/security/ROLE_PERMISSION_MATRIX.md`,
  `docs/security/TENANT_SECURITY_REPORT.md`

## Context

Sprint 1 vraagt identity, organisaties, RBAC op platform-, organisatie-
en eventniveau, configureerbare least-privilege rechten voor medewerkers,
partners en externe verkopers, scoped API-credentials, auditing,
supportmodus en een MFA-basis. Het databasedocument (§2, §13) beschrijft
de kern, maar laat een aantal keuzes open: hoe platformrollen worden
toegekend, hoe partners zich onderscheiden van medewerkers, de vorm van
uitnodigingen, het keyformaat en de details van supportsessies. Die
keuzes worden hier vastgelegd in plaats van stilzwijgend gemaakt.

## Beslissing

1. **Permissioncatalogus in code.** `PermissionCatalog` definieert de
   permissions (met `scope_type`, `event_scopable` en `staff_only`) en de
   rolsjablonen. `ticketos:access-sync` synchroniseert ze idempotent naar
   de database. Code controleert altijd permissions, nooit rolnamen.
   Organisaties kunnen eigen rollen maken (`roles.organization_id`).
2. **Platformrollen via `user_platform_roles`** (nieuwe tabel:
   `user_id`, `role_id`, `granted_by`, uniek per paar). Ze worden
   toegekend via het geauditeerde commando `ticketos:platform-role`; een
   UI volgt in Sprint 5. Alle platformroutes vereisen MFA.
3. **Soort lidmaatschap** (`organization_memberships.kind`: `staff`,
   `partner`, `external_seller`). Permissions met `staff_only` worden
   voor partners en externe verkopers nooit effectief. Zo kunnen
   organisatoren partners en verkopers rechten geven zonder ze ooit
   beheerrechten te kunnen geven.
4. **Least privilege bij delegatie.** Toekennen, verwijderen en rollen
   maken kan alleen met permissions die de actor zelf heeft. Leden
   beheren kan alleen als de actor alle permissions van het doel heeft.
   De laatste owner is beschermd onder een row lock.
5. **Eventscope** via `membership_roles.event_id`. Uniciteit via de
   gegenereerde kolom `event_scope` (NULL wordt 0). De foreign key naar
   `events` volgt zodra die tabel bestaat (Sprint 2).
6. **Uitnodigingen** (`organization_invitations` en
   `organization_invitation_roles`):
   - het token is 64 random tekens, opgeslagen als SHA-256;
   - de uitnodiging is gebonden aan het e-mailadres en vervalt na 7
     dagen;
   - accept vereist een geverifieerd adres, loopt onder row lock en is
     idempotent;
   - elke fout geeft één generieke `404`;
   - de audit bewaart alleen een hash van het adres.
7. **API-keys.**
   - Formaat: `tkos_<env>_<12 tekens prefix>_<48 tekens secret>`.
   - Opslag: prefix plus SHA-256-hash van het secret.
   - Weergave: één keer zichtbaar, met `Cache-Control: no-store`.
   - Rechten: `scopes_json` met een gesloten scopecatalogus, en default
     deny op routes zonder `scope:`.
   - Levenscyclus: rotatie met optionele grace (maximaal 24 uur) en
     intrekking.
   - Rate limit per credential.
   - Extra kolommen: `public_id`, `rate_limit_per_minute`, `created_by`,
     `rotated_from_id`, `revoked_by`.
8. **Supportsessies.**
   - `support_sessions` krijgt `public_id`, `access_level`
     (`read_only`/`read_write`) en `end_reason`.
   - Een sessie is gebonden aan operator en organisatie, heeft een
     reden van minstens 15 tekens en duurt maximaal 120 minuten.
   - Elke request in een sessie wordt geauditeerd.
   - `audit_logs` krijgt `support_session_id` en `actor_credential_id`
     (en een foreign key op `organization_id`).
   - De effectieve permissions per niveau staan in config.
9. **Mobiele tokens.** Sanctum personal access tokens (`tkos_pat_`) met
   een levensduur van 15 minuten, plus een eigen tabel `refresh_tokens`:
   - opgeslagen als SHA-256 binnen een family;
   - rotatie bij elk gebruik;
   - hergebruik trekt de hele family in.
10. **MFA-basis.** TOTP (RFC 6238, `pragmarx/google2fa`):
    - het secret wordt versleuteld opgeslagen (`users.mfa_secret`);
    - replaybescherming per tijdstap;
    - 8 eenmalige recovery codes, als bcrypt-hashes in een versleutelde
      kolom.
    MFA is verplicht voor platformroutes en optioneel afdwingbaar per
    organisatie (`settings_json.security.require_mfa`).
    WebAuthn/passkeys en verplichte MFA voor alle organisatorrollen zijn
    **niet** in deze sprint opgenomen (zie Gevolgen).
11. **Exports** (`data_exports`): asynchrone job, tenantpad
    `tenants/{org}/exports/{id}.csv`, CSV-formule-injectiebescherming,
    vervaltijd en een geauditeerde download.
12. **Organisatiestatus bij aanmaak is `pending`.** Activatie gebeurt
    door het platform (`platform.organizations.manage`, met reden). In
    `pending` werken leden al aan de configuratie; verkoop zal in latere
    sprints een `active` organisatie vereisen.

## Alternatieven

| Optie | Voordelen | Nadelen |
| ----- | --------- | ------- |
| Platformrollen als rollen met `organization_id = NULL` in `membership_roles` via een "platform-organisatie" | Eén toekenningstabel | Vermengt platform en tenant; een platformrol zou als tenantlidmaatschap lekken |
| Partners als aparte entiteit (eigen tabel en login) | Sterke scheiding | Dubbele identity; partners kunnen dan geen gewone gebruikers zijn met meerdere organisaties |
| Spatie laravel-permission | Bekend pakket | Geen tenant-/eventscope, staff-only of subsetregel zonder aanpassingen; rolnamen in code-checks |
| API-key als bcrypt | Trage hash | Elke request zou een dure hash vragen; SHA-256 volstaat bij 288 bits entropie |
| Supporttoegang via impersonatie (inloggen als de klant) | Eenvoudig | Audittrail toont de klant als actor, geen niveau of verval: strijdig met PRD/Architecture |

## Gevolgen

- **Positief:**
  - Tenantisolatie heeft meerdere lagen en is getest (zie het
    beveiligingsrapport).
  - Rollen zijn configureerbaar zonder dat escalatie mogelijk is.
  - Integraties krijgen minimale scopes.
  - Supporttoegang is altijd zichtbaar en traceerbaar.
- **Negatief / risico's:**
  - Extra tabellen en kolommen ten opzichte van Database §2.
    `TICKETOS_DATABASE.md` is bijgewerkt met een verwijzing naar deze
    ADR.
  - TOTP is phishbaar. Passkeys/WebAuthn blijven een open punt.
  - Echte parallelle concurrencytests zijn nog niet uitgevoerd (zie het
    rapport).
- **Resterende MFA-implementatie (concreet):**
  1. WebAuthn/passkeys als tweede factor (`web-auth/webauthn-lib`) met
     een tabel `user_webauthn_credentials`.
  2. Self-service-UI in de webapps voor MFA-setup en -uitschakelen. De
     API (`/me/mfa/*`) bestaat al, de UI nog niet.
  3. Herauthenticatie ("step-up") voor gevoelige acties (API-key
     aanmaken, owner-overdracht).
  4. Platformbeleid om MFA verplicht te maken voor alle owners en
     admins, met een overgangstermijn.
  5. Herstelprocedure via support bij verlies van alle factoren, met
     identiteitscontrole en audit.
- **Nu te doen:** de producteigenaar keurt de punten 2, 3, 7, 8 en 12
  goed. Daarna gaat de status naar Accepted.

## Validatie

- Feature- en unit-tests: `CrossTenantIsolationTest`, `RoleBoundariesTest`,
  `InvitationTest`, `ApiCredentialTest`, `SupportModeTest`, `MfaTest`,
  `AuthenticationTest`, `SensitiveActionsAuditTest`, `MemberExportTest`
  en `PermissionCatalogTest`.
- OpenAPI-contracttest (alle routes zijn in beide richtingen
  gedocumenteerd).
