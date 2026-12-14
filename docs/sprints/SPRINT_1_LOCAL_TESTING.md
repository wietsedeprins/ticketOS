# Sprint 1 — Lokale testhandleiding

Doel: op je eigen machine (Mac Apple Silicon, Intel-Mac of Linux)
uitsluitend via Docker aantonen dat Sprint 1 werkt. Het gaat om:
identity, organisaties, rollen, tenantisolatie, API-keys, audit en
supportmodus. Je hebt geen lokale PHP, Node, MariaDB of Redis nodig.
Algemene uitleg en poorten: [`docs/LOCAL_DEVELOPMENT.md`](../LOCAL_DEVELOPMENT.md).
Sprint 0-basischecks (health, logs, S3, queue):
[`SPRINT_0_LOCAL_TESTING.md`](SPRINT_0_LOCAL_TESTING.md).

## 0. Vereisten

- Docker Desktop (of Docker Engine) met Compose v2.20+ (`docker compose version`).
- Git, ongeveer 5 GB vrije schijf.
- Vrije poorten 8080, 5173–5175, 8025, 8333, 33060 en 63790.
- Optioneel voor mobiel: Flutter 3.50.x (buiten Docker).
- Optioneel: een authenticator-app (Google Authenticator, 1Password, …)
  voor de MFA-accounts. Je kunt codes ook met Docker genereren (§5).

## 1. Clone en branch

```bash
git clone https://github.com/wietsedeprins/ticketOS.git ticketos-sprint1
```

```bash
cd ticketos-sprint1
```

```bash
git checkout claude/zealous-cerf-2dbawz
```

Na de merge gebruik je gewoon `main`.

**Bestaande clone van Sprint 0?** Gebruik dan:

```bash
git fetch origin && git checkout claude/zealous-cerf-2dbawz && git pull
```

## 2. Configuratie

```bash
cp backend/.env.example backend/.env
```

Alleen op Linux (bestandsrechten):

```bash
cp .env.example .env && sed -i "s/^HOST_UID=.*/HOST_UID=$(id -u)/; s/^HOST_GID=.*/HOST_GID=$(id -g)/" .env
```

Heb je al een `backend/.env` van Sprint 0? Die werkt nog: alle nieuwe
variabelen (`TICKETOS_*`, `SANCTUM_*`) hebben veilige defaults. Wil je ze
expliciet zien, kopieer dan het blok `# --- Identity (Sprint 1 …` uit
`backend/.env.example`.

> Gebruik in de browser **`localhost`**, niet `127.0.0.1`. De
> sessiecookie en CSRF zijn aan de origin gebonden.

## 3. Bouwen en starten

```bash
docker compose config --quiet && echo "compose OK"
```

```bash
docker compose build
```

```bash
docker compose up -d --wait
```

```bash
docker compose ps
```

Verwacht: `app`, `queue`, `scheduler`, `nginx`, `mariadb`, `redis`,
`mailpit`, `s3` en `frontend` staan op `Up … (healthy)`; `s3-init`
staat op `Exited (0)`.

**MariaDB-upgrade.** Compose gebruikt nu MariaDB 13.1 (Sprint 0 gebruikte
11.4). Met `MARIADB_AUTO_UPGRADE=1` upgradet een bestaand volume zichzelf
bij de eerste start. Controle:

```bash
docker compose logs mariadb | grep -i "upgrade"
```

Verwacht: `Finished mariadb-upgrade` (alleen bij een bestaand volume).

## 4. Migraties en demo-data

Nieuwe migraties toepassen en de demo-data laden. Bestaande data blijft
behouden, en de seeder slaat zichzelf over als de data al bestaat:

```bash
docker compose exec app php artisan migrate --seed
```

Verwacht: 7 nieuwe migraties `2026_12_14_000100 … 000700` op `DONE` en
de melding `Seeded demo organizations A and B and platform accounts`.

Helemaal opnieuw beginnen. **Dit wist alle data in de lokale database
`ticketos`:**

```bash
docker compose exec app php artisan migrate:fresh --seed
```

Permissioncatalogus opnieuw synchroniseren (idempotent; nodig na
codewijzigingen aan rollen):

```bash
docker compose exec app php artisan ticketos:access-sync
```

Migratie-rollback bewijzen (optioneel):

```bash
docker compose exec app php artisan migrate:rollback --step=7 && docker compose exec app php artisan migrate --seed
```

## 5. Testaccounts (synthetisch, alleen lokaal)

Wachtwoord voor **alle** accounts: `TicketOS-demo-2026`

| Account | Organisatie / rol | Soort | MFA |
|---|---|---|---|
| `owner.a@example.test` | Demo Festival A: `organization_owner` | staff | nee |
| `admin.a@example.test` | Demo Festival A: `organization_admin` | staff | nee |
| `events.a@example.test` | Demo Festival A: `event_manager` | staff | nee |
| `scanner.a@example.test` | Demo Festival A: `scanner` | staff | nee |
| `partner.a@example.test` | Demo Festival A: `external_partner` | partner | nee |
| `seller.a@example.test` | Demo Festival A: `ticket_seller` | external_seller | nee |
| `owner.b@example.test` | Demo Club B: `organization_owner` | staff | nee |
| `superadmin@example.test` | platform: `platform_superadmin` | — | **ja** |
| `support@example.test` | platform: `support_agent` | — | **ja** |

MFA-secret van de platformaccounts (lokaal, publiek bekend, nooit in
productie): `JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP`. Voeg het toe aan je
authenticator-app, of genereer de huidige code met Docker:

```bash
docker compose exec app php -r 'require "vendor/autoload.php"; echo (new PragmaRX\Google2FA\Google2FA)->getCurrentOtp("JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP"), PHP_EOL;'
```

Een code werkt **één keer** (replaybescherming). Wacht voor een tweede
login op de volgende code (30 s).

Zelf een platformrol toekennen of intrekken (geauditeerd):

```bash
docker compose exec app php artisan ticketos:platform-role admin.a@example.test support_agent --reason="Lokale test van supportrollen"
```

## 6. Testen in de browser

Mails (verificatie, wachtwoordreset, uitnodigingen) komen binnen in
Mailpit: http://localhost:8025.

### 6.1 Organisatorportaal: http://localhost:5174

1. **Aanmelden** als `owner.a@example.test`. Verwacht: lijst "Jouw
   organisaties" met *Demo Festival A*.
2. **Openen** → tabbladen Leden, Uitnodigingen en API-sleutels.
3. **Uitnodigen:** tab Uitnodigingen → e-mail `nieuw@example.test`, type
   Medewerker, rol *Scanner* → Uitnodiging versturen. In Mailpit staat de
   mail; de link bevat alleen een token.
4. **Uitnodiging aanvaarden:** meld af → Account aanmaken met
   `nieuw@example.test` → bevestig je e-mail via de link in Mailpit →
   open de uitnodigingslink uit de eerste mail. Verwacht: "Je bent nu lid
   van Demo Festival A".
5. **API-sleutel:** als owner, tab API-sleutels → naam en scope
   `organization:read` → Aanmaken. Verwacht: een gele kaart met de
   sleutel. Na "Ik heb de sleutel bewaard" is hij weg en is alleen de
   prefix nog zichtbaar.
6. **Rolgrenzen:** meld aan als `scanner.a@example.test`. Verwacht: geen
   tabbladen voor leden en API-sleutels. Als `admin.a@example.test` kun
   je de owner niet schorsen; dat geeft de melding dat je die rechten
   niet hebt.
7. **Wachtwoord vergeten:** link op de aanmeldpagina → mail in Mailpit →
   nieuw wachtwoord instellen (minstens 12 tekens).
8. **Taal:** wissel NL/FR/EN rechtsboven. Ook serverfouten volgen de taal.

### 6.2 Platformconsole: http://localhost:5175

1. Meld aan als `support@example.test` → het formulier vraagt een
   **verificatiecode** (§5).
2. Dashboard → bij *Demo Festival A* kies je "Supportsessie starten" →
   reden (minstens 15 tekens, bijvoorbeeld `Ticket #1: uitnodiging komt
   niet aan`), niveau *alleen lezen*, 15 minuten → Starten.
3. Verwacht: een **oranje supportbanner** bovenaan op elke pagina, met
   organisatie, niveau, resterende minuten, reden en een stopknop. De
   organisatie en haar leden zijn zichtbaar.
4. "Supportsessie beëindigen" → de banner verdwijnt.
5. Meld aan als `owner.a@example.test` in het organisatorportaal. De
   auditlog van A bevat de supportsessie (zie de curl-variant in §7.4).
6. Een account zonder MFA met een platformrol ziet de melding dat MFA
   eerst moet worden geactiveerd.

## 7. Testen met curl (API)

Shellvariabelen hieronder gelden per terminalsessie.

### 7.1 Mobiele tokens (owner A)

```bash
B=http://localhost:8080/api/v1
```

```bash
TOKEN=$(curl -s -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"email":"owner.a@example.test","password":"TicketOS-demo-2026","device_name":"curl"}' $B/auth/tokens | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['access_token'])"); echo ${TOKEN:0:12}
```

Verwacht: iets als `5|tkos_pat_`. Het access token is 15 minuten geldig.

```bash
ORG_A=$(curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $B/me | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['memberships'][0]['organization']['id'])"); echo $ORG_A
```

### 7.2 Tenantisolatie

ID van organisatie B opzoeken (alleen lokaal, rechtstreeks in de DB):

```bash
ORG_B=$(docker compose exec -T mariadb mariadb -uticketos -pticketos-local-only ticketos -N -e "SELECT public_id FROM organizations WHERE slug='demo-club-b'" | tr -d '\r'); echo $ORG_B
```

```bash
curl -s -o /dev/null -w "%{http_code}\n" -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $B/organizations/$ORG_B/members
```

Verwacht: `404`. Ook `?organization_id=$ORG_B` of de header
`X-Organization-Id: $ORG_B` op een URL van A verandert niets:

```bash
curl -s -H "Authorization: Bearer $TOKEN" -H "X-Organization-Id: $ORG_B" -H 'Accept: application/json' "$B/organizations/$ORG_A?organization_id=$ORG_B" | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['attributes']['name'])"
```

Verwacht: `Demo Festival A`.

### 7.3 API-key met scopes

```bash
KEY=$(curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"name":"Lokale test","scopes":["organization:read"]}' $B/organizations/$ORG_A/api-credentials | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['attributes']['key'])"); echo ${KEY:0:23}…
```

```bash
curl -s -H "X-API-Key: $KEY" -H 'Accept: application/json' $B/integration/whoami
```

Verwacht: credential en organisatie *Demo Festival A*.

```bash
curl -s -o /dev/null -w "%{http_code}\n" -H "X-API-Key: $KEY" -H 'Accept: application/json' $B/organizations/$ORG_A/members
```

Verwacht: `403` (`insufficient_scope`, default deny). Een ingetrokken of
gewijzigde key geeft `401 invalid_api_key`.

### 7.4 Supportmodus via de API

```bash
CODE=$(docker compose exec -T app php -r 'require "vendor/autoload.php"; echo (new PragmaRX\Google2FA\Google2FA)->getCurrentOtp("JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP");')
```

```bash
ST=$(curl -s -H 'Accept: application/json' -H 'Content-Type: application/json' -d "{\"email\":\"support@example.test\",\"password\":\"TicketOS-demo-2026\",\"device_name\":\"curl\",\"mfa_code\":\"$CODE\"}" $B/auth/tokens | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['access_token'])")
```

```bash
SID=$(curl -s -H "Authorization: Bearer $ST" -H 'Accept: application/json' -H 'Content-Type: application/json' -d "{\"organization_id\":\"$ORG_A\",\"reason\":\"Lokale test: klant vraagt hulp bij uitnodigingen\",\"access_level\":\"read_only\",\"duration_minutes\":15}" $B/platform/support-sessions | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['id'])"); echo $SID
```

```bash
curl -s -D - -o /dev/null -H "Authorization: Bearer $ST" -H "X-Support-Session: $SID" -H 'Accept: application/json' $B/organizations/$ORG_A | grep -i "^HTTP\|x-ticketos-support"
```

Verwacht: `200` met de headers `X-TicketOS-Support-Session` en
`X-TicketOS-Support-Expires-At`. Zonder de header `X-Support-Session`
krijgt de operator `404`. Een schrijfactie in `read_only` geeft `403`:

```bash
curl -s -o /dev/null -w "%{http_code}\n" -X PATCH -H "Authorization: Bearer $ST" -H "X-Support-Session: $SID" -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"name":"x"}' $B/organizations/$ORG_A
```

```bash
curl -s -o /dev/null -w "%{http_code}\n" -X POST -H "Authorization: Bearer $ST" -H 'Accept: application/json' $B/platform/support-sessions/$SID/end
```

Audittrail controleren:

```bash
docker compose exec mariadb mariadb -uticketos -pticketos-local-only ticketos -e "SELECT action, actor_type, COUNT(*) n FROM audit_logs WHERE action LIKE 'support%' GROUP BY action, actor_type;"
```

Verwacht: `support_session.started`, `support.request` (één per request,
ook de geweigerde) en `support_session.ended`.

Verlopen sessies worden elke minuut door de scheduler gesloten. Handmatig:

```bash
docker compose exec app php artisan ticketos:support-expire
```

## 8. Geautomatiseerde tests

Backend (186 tests, MariaDB `ticketos_testing` en Redis):

```bash
docker compose exec app php artisan test
```

Alleen de Sprint 1-beveiligingssuites:

```bash
docker compose exec app php artisan test --filter='CrossTenantIsolationTest|RoleBoundariesTest|InvitationTest|ApiCredentialTest|SupportModeTest|SensitiveActionsAuditTest|MemberExportTest'
```

Codestijl:

```bash
docker compose exec app ./vendor/bin/pint --test
```

Frontend (ESLint, vue-tsc, Vitest en de productiebuild van de drie apps):

```bash
docker compose exec frontend npm run check
```

Mobiel (lokale Flutter 3.50.x, buiten Docker; ongewijzigd in Sprint 1):

```bash
cd apps/mobile && flutter pub get && flutter analyze && flutter test
```

## 9. Logs

```bash
docker compose logs --tail=200 app nginx queue scheduler
```

Mails: http://localhost:8025. Auditlog van één organisatie via de API:

```bash
curl -s -g -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' "$B/organizations/$ORG_A/audit-logs?page[limit]=10" | python3 -m json.tool | head -40
```

Logs en auditrecords bevatten geen wachtwoorden, tokens of key-secrets.

## 10. Stoppen en resetten

```bash
docker compose down
```

> ⚠️ **`docker compose down -v` wist ook alle Docker-volumes.** Dat zijn
> de MariaDB-databases (alle lokale accounts, organisaties en
> auditlogs), Redis-data, S3-bestanden en het `node_modules`-volume.
> Dit is onomkeerbaar. Daarna zijn §3 en §4 opnieuw nodig.

```bash
docker compose down -v
```

## 11. Troubleshooting

| Symptoom | Oorzaak en oplossing |
|---|---|
| Inloggen in de browser geeft "Je sessie is verlopen" of `419` | Je gebruikt `127.0.0.1` of een andere host dan `localhost:5174`/`5175`, of cookies zijn geblokkeerd. Open via `http://localhost:…`. Bij een eigen host: voeg die toe aan `SANCTUM_STATEFUL_DOMAINS` in `backend/.env` en voer `docker compose restart app` uit. |
| `400 session_unavailable` bij `/auth/login` met curl | Bedoeld gedrag: sessielogin is alleen voor de SPA. Gebruik voor curl `POST /auth/tokens`. |
| `401 mfa_required` | Het account heeft MFA: stuur `mfa_code` mee (§5). |
| `401 invalid_mfa_code` bij een juiste code | De code werd al gebruikt (replaybescherming). Wacht op de volgende code, of de klok van je toestel loopt verkeerd. |
| `429 too_many_requests` bij inloggen | Rate limit (5 per minuut per e-mailadres en IP). Wacht een minuut. |
| `403 mfa_enrollment_required` op platformroutes | Platformaccounts zonder MFA worden geweigerd. Gebruik `superadmin@`/`support@` of activeer MFA via `POST /me/mfa/setup` en `/confirm`. |
| `403 email_not_verified` | Bevestig het e-mailadres via de mail in Mailpit, of verstuur hem opnieuw via de knop in het portaal. |
| Geen mails in Mailpit | De queue worker draait niet: `docker compose ps queue` en `docker compose logs queue`. |
| Export blijft op `pending` | Idem: de queue worker moet draaien. |
| Nieuwe organisatie staat op "Wacht op controle" | Bedoeld gedrag (ADR-0011 §12). Activeren: `PUT /platform/organizations/{id}/status` als superadmin, of in de DB. |
| MariaDB start niet na de update | Kijk in `docker compose logs mariadb`. Bij een oud volume moet `MARIADB_AUTO_UPGRADE` aanstaan (standaard in compose). Kun je je lokale data missen, dan helpt `docker compose down -v` (wist alles, zie §10). |
| Frontendcontainer herstart steeds | `docker compose logs frontend`. Vaak een mislukte `npm ci` (netwerk of proxy). Herstarten: `docker compose restart frontend`. |
| `Class … not found` na een `git pull` | `docker compose exec app composer install`, daarna `docker compose restart app queue scheduler`. |
