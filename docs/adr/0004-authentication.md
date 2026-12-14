# ADR-0004: Authenticatie voor web, mobiel en integraties

- **Status:** Accepted
- **Datum:** 2026-12-12 (voorgesteld), 2026-12-13 (aanvaard)
- **Beslissers:** producteigenaar
- **Gerelateerd:** Architecture §10, §14, §17 ("OIDC-provider versus first-party auth" staat expliciet open); API §2

## Context

Drie soorten clients: de webapps (storefront, organisatorportaal,
platformconsole), de Flutter-app (bezoeker, scanner, medewerkers) en
servers van partners/POS. Eisen: MFA voor platformbeheer, kortlevende
tokens met rotatie en revocation, scoped API-credentials, geen tokens in
localStorage.

Sprint 0 implementeert **geen** authenticatie; de OpenAPI-spec declareert
alleen `bearerAuth` en `apiKey` als placeholder.

## Beslissing

Aanvaard door de producteigenaar op 2026-12-13: Sanctum first-party
als start, **geen SSO bij lancering**.


1. **Webapps:** first-party sessie-authenticatie met Laravel Sanctum
   (stateful, HttpOnly + Secure + SameSite cookies, CSRF-bescherming),
   sessies in Redis. Geen tokens in de browser.
2. **Flutter-app:** Sanctum personal access tokens met korte levensduur +
   refresh-tokenrotatie (eigen tabel), opgeslagen in platform secure
   storage; revocation per toestel.
3. **Partnerintegraties:** eigen `api_credentials` (Database §2): prefix +
   gehashte secret, scopes, vervaldatum, rotatie, rate limit per credential.
4. **MFA:** TOTP verplicht voor platformbeheer, aanbevolen/afdwingbaar voor
   organisatoradmins.
5. **OIDC** (Keycloak/Zitadel/Entra) blijft een latere optie voor SSO met
   grote organisatoren; het datamodel (`users` los van identity provider)
   houdt die deur open.

## Alternatieven

| Optie | Voordelen | Nadelen |
| --- | --- | --- |
| Sanctum first-party (gekozen) | eenvoudig, Laravel-native, geen extra infra | SSO later apart toevoegen |
| Laravel Passport (OAuth2-server) | volledige OAuth2-flows voor derden | complexer, meer onderhoud |
| Externe OIDC-provider | SSO, MFA en beheer out-of-the-box | extra component/kosten, afhankelijkheid, EU-hosting te regelen |

## Gevolgen

- Sprint 1 implementeert Laravel Sanctum (webcookies + mobiele tokens met
  refresh-rotatie), `api_credentials` en TOTP-MFA voor platformbeheer.
- SSO/OIDC is geen lanceringsvereiste. Wordt het later gevraagd, dan komt
  er een nieuwe ADR; het datamodel houdt die optie open.
