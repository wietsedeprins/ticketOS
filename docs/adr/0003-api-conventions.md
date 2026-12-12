# ADR-0003: REST API — versionering, envelopes, foutcodes, correlation ID

- **Status:** Accepted
- **Datum:** 2026-12-12
- **Gerelateerd:** `docs/TICKETOS_API.md` §1, §10–13; CLAUDE.md §14

## Beslissing

- **Prefix en versie:** `/api/v1`. Elke major versie heeft een eigen
  routebestand (`backend/routes/api/v1.php`) en wordt gemount in
  `routes/api.php`. Breaking changes ⇒ nieuwe major versie.
- **Contract:** OpenAPI 3.1 in `backend/openapi/v1.yaml` (naast de code,
  zodat het in de container en in tests beschikbaar is). CI lint het
  contract (Redocly) en `OpenApiContractTest` faalt wanneer een route en
  het contract uiteenlopen.
- **Succes:** `{ "data": …, "meta": { "correlation_id": … } }`.
- **Fout:** `{ "error": { "code", "message", "details", "correlation_id" } }`
  met correcte HTTP-status. `code` is stabiel en machineleesbaar;
  `message` is gelokaliseerd (NL/FR/EN via `Accept-Language`).
  Domeinfouten gooien `App\Exceptions\ApiException(code, message, status, details)`.
- **Geen interne details:** onverwachte fouten geven altijd
  `internal_error` zonder stacktrace, SQL of paden — ook met
  `APP_DEBUG=true`. Details staan in de logs onder dezelfde correlation ID.
- **Correlation ID:** header `X-Correlation-ID`. Een geldige client-ID
  (8–64 tekens `[A-Za-z0-9._:-]`) wordt overgenomen, anders genereren we
  een UUID. Nginx zet er één als de client niets stuurt.
- **Rate limiting:** named limiters `api` (per gebruiker of IP) en `health`.
  Waarden in `config/ticketos.php`.
- **Idempotency-Key:** header gereserveerd voor financiële en
  niet-idempotente mutaties; middleware + opslag komen met de eerste
  mutatie-endpoints (Sprint 2/3).
- **Beveiligingsheaders:** `nosniff`, `X-Frame-Options: DENY`,
  `Cache-Control: no-store, private` op alle `/api/*`-responses.
