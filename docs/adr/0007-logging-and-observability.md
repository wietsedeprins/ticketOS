# ADR-0007: Gestructureerde logs, correlation ID en health probes

- **Status:** Accepted
- **Datum:** 2026-12-12
- **Gerelateerd:** CLAUDE.md §17, Architecture §15, API §1

## Beslissing

**Logs**
- Standaardkanaal `stderr_json`: één JSON-object per regel op stderr
  (Monolog `JsonFormatter`), verzameld door Docker/log shipper. Alternatief
  `json_file` voor hosts zonder shipper.
- Elke regel bevat `datetime` (ISO-8601 UTC, µs), `level_name`, `message`,
  `context` en `extra` met `service`, `environment` en `correlation_id`.
- `SensitiveDataRedactor` maskeert sleutels met o.a. `password`, `token`,
  `secret`, `authorization`, `api_key`, `card_number`, `cvc`, `iban`,
  `qr_payload` in context én extra. Dezelfde redactor beschermt
  audit-snapshots.
- Client-IP en user-agent worden in *hidden* Context bewaard: beschikbaar
  voor auditlogging, nooit in logregels (dataminimalisatie).
- Nginx schrijft JSON access logs met correlation ID en pad **zonder**
  querystring (die kan tokens bevatten).

**Correlation ID**
- Middleware `AssignCorrelationId` (globaal, eerste in de stack) zet de ID
  in Laravel Context; Context reist automatisch mee naar queued jobs en
  verschijnt in elke logregel. Console-commando's en jobs zonder ID
  krijgen er een.

**Health**
- `GET /api/v1/health` — liveness, geen afhankelijkheden.
- `GET /api/v1/health/ready` — readiness: database (`SELECT 1`), Redis
  (`PING` op `default` en `cache`), storage (read-only existence check).
  503 bij falende kritieke check; `degraded` bij falende niet-kritieke.
  Nooit hostnamen, credentials of foutmeldingen in de response.
- Laravel `/up` blijft beschikbaar voor eenvoudige uptime checks.

**Audit**
- `audit_logs` is append-only: model-guard (update/delete ⇒ exception),
  geen mass assignment, en op MariaDB triggers die `UPDATE`/`DELETE`
  weigeren. Schrijven enkel via `App\Domain\Audit\AuditLogger`.
- Let op productie: triggers aanmaken vereist het `TRIGGER`-privilege (en
  bij binlogging eventueel `log_bin_trust_function_creators`). De
  migratiegebruiker moet dat hebben; de runtime-gebruiker niet.

## Later

Metrics (latency, queue depth, payment failures, scan conflicts) en
alerting: keuze stack (bv. Prometheus/Grafana, Sentry/GlitchTip in EU)
bij de hostingbeslissing.
