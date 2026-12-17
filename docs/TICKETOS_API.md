# TicketOS --- API-structuur en Integratiecontracten

**API-baseline:** REST/JSON, `/api/v1`\
**Contract:** OpenAPI 3.x als machineleesbare bron\
**Integratiestijl:** API + signed webhooks\
**Tijd:** ISO-8601 UTC in responses

## 1. Algemene conventies

Base URL voorbeeld: `https://api.ticketos.example/api/v1`

Headers: - `Authorization: Bearer <token>` voor user/OAuth tokens. -
`X-API-Key` uitsluitend voor credentials die expliciet zo ontworpen
zijn. - `Idempotency-Key: <unique-key>` voor financiële en
niet-idempotente mutaties. - `X-Correlation-ID: <uuid>` voor end-to-end
tracing. - `Accept: application/json`. -
`Content-Type: application/json`.

Responses gebruiken consistente JSON-resources. Publieke IDs zijn
niet-sequentieel en vormen geen autorisatiecontrole.

### Succesresponse

``` json
{
  "data": {
    "id": "01JEXAMPLE...",
    "type": "event",
    "attributes": {
      "name": "Example Festival",
      "status": "published"
    }
  },
  "meta": {
    "correlation_id": "uuid"
  }
}
```

### Foutresponse

``` json
{
  "error": {
    "code": "inventory_unavailable",
    "message": "The requested quantity is not available.",
    "details": {},
    "correlation_id": "uuid"
  }
}
```

Gebruik correcte HTTP-statuscodes: 200, 201, 202, 204, 400, 401, 403,
404, 409, 422, 429 en 500/503.

## 2. Authenticatie en autorisatie

### Gebruikers

-   Web/mobile user authentication via secure session of
    token/OIDC-strategie.
-   MFA voor platformbeheer; organisatoradmins minstens sterk
    aanbevolen.
-   Access tokens kortlevend; refresh tokenrotatie en revocation.
-   Rollen en permissions server-side controleren.

### Serverintegraties

-   Per organisatie aangemaakte API credentials met scopes.
-   Secrets slechts één keer tonen en gehashed opslaan.
-   Rotatie, vervaldatum en intrekking.
-   IP allowlisting optioneel, nooit enige beveiligingslaag.
-   Rate limiting per credential en tenant.

### Scopes (voorbeelden)

-   `organization:read` (Sprint 1: organisatieprofiel en `GET /integration/whoami`)
-   `events:read`, `events:write`
-   `tickets:read`, `tickets:write`
-   `orders:read`, `orders:create`
-   `payments:read`
-   `access:validate`, `access:sync`
-   `customers:read`, `customers:write`
-   `reports:read`
-   `webhooks:manage`

Least privilege is verplicht. Financiële mutaties vereisen afzonderlijke
scopes en eventueel aanvullende goedkeuring.

Implementatie Sprint 1 (ADR-0004, ADR-0011): webapps gebruiken een
Sanctum-sessiecookie met CSRF (`GET /sanctum/csrf-cookie`, header
`X-XSRF-TOKEN`), de mobiele app kortlevende bearer tokens met
refresh-rotatie (`POST /auth/tokens`, `POST /auth/tokens/refresh`),
integraties de header `X-API-Key`. Routes zonder expliciete scope
weigeren API-keys (default deny). Het volledige contract staat in
`backend/openapi/v1.yaml`; rollen en rechten in
`docs/security/ROLE_PERMISSION_MATRIX.md`.

## 3. Endpointstructuur

### Identity en organisaties

-   `GET /me`
-   `GET /organizations`
-   `GET /organizations/{organizationId}`
-   `GET /organizations/{organizationId}/members`
-   `POST /organizations/{organizationId}/invitations`
-   `PATCH /organizations/{organizationId}/members/{membershipId}`
-   `GET /organizations/{organizationId}/roles`
-   `PUT /organizations/{organizationId}/members/{membershipId}/roles`

### Events en catalogus

-   `GET /organizations/{organizationId}/events`
-   `POST /organizations/{organizationId}/events`
-   `GET /events/{eventId}`
-   `PATCH /events/{eventId}`
-   `POST /events/{eventId}/publish`
-   `GET /events/{eventId}/ticket-types`
-   `POST /events/{eventId}/ticket-types`
-   `PATCH /ticket-types/{ticketTypeId}`
-   `GET /events/{eventId}/availability`

> **Implementatie Sprint 2 (ADR-0012):**
>
> - De catalogus- en reservatieroutes staan genest onder
>   `/organizations/{organizationId}`: `venues`, `events`,
>   `events/{eventId}/{publish,status,availability,access-zones,ticket-types}`,
>   `events/{eventId}/ticket-types/{ticketTypeId}/price-rules`,
>   `sales-channels`, `promotions` en `reservations`.
> - Scopes voor API-keys: `events:read`/`events:write` voor de
>   catalogus, `orders:create`/`orders:read` voor reservaties.
>   Verkoopkanalen beheren (schrijven) en promoties kan alleen een
>   ingelogd lid, niet een API-key.
> - Tijden zonder offset worden gelezen in de tijdzone van het event.
> - De volledige specificatie staat in `backend/openapi/v1.yaml`.

### Publieke storefront

-   `GET /storefront/events`
-   `GET /storefront/organizations/{slug}`
-   `GET /storefront/events/{eventSlug}`
-   `POST /storefront/events/{eventId}/reservations`
-   `POST /storefront/orders`
-   `GET /storefront/orders/{orderPublicId}`

Publieke endpoints geven alleen gepubliceerde, publieke informatie
terug. Geen interne voorraad- of klantgegevens lekken.

### Sprint 3-implementatie (ADR-0013, Proposed)

Het OpenAPI-contract (`backend/openapi/v1.yaml`) is leidend. Verschillen
met de oorspronkelijke schets hierboven:

-   **Storefront (publiek, geen login):**
    `GET /storefront/events`, `GET /storefront/organizations/{slug}`,
    `GET /storefront/organizations/{slug}/events/{eventSlug}?channel=…`,
    `POST /storefront/checkout` (reservatie + order + betaling in één
    idempotente call, `Idempotency-Key` UUID verplicht),
    `GET /storefront/orders/{order}` en
    `POST /storefront/orders/{order}/payments` (header
    `X-Order-Token`), `GET /storefront/orders/{order}/tickets.pdf`
    (signed URL), `GET /storefront/domains/resolve`,
    `GET /storefront/domains/tls-allowed`.
-   **Organisator** (onder `/organizations/{organization}`): `orders`,
    `orders/{order}`, `orders/{order}/refunds` (`Idempotency-Key`),
    `orders/{order}/cancel`, `orders/{order}/resend-confirmation`,
    `refunds/{refund}/retry`, `branding`, `domains`,
    `domains/{domain}/verify`, `commerce-settings`,
    `payment-accounts/sandbox`.
-   **Webhooks:** `POST /webhooks/payments/{provider}`.
-   Er is geen apart `POST /orders/{id}/payments` voor organisatoren en
    geen `GET /payments/{id}`: betalingen staan in de orderdetail.
    API-keys hebben alleen `orders:read`.
-   Foutcodes: `idempotency_key_conflict`, `order_not_payable`,
    `payment_attempts_exceeded`, `payment_method_unavailable`,
    `payment_provider_unavailable` (502), `order_not_refundable`,
    `refund_exceeds_balance`, `ticket_not_refundable`,
    `refund_not_retryable`, `order_not_cancellable`, `order_not_paid`,
    `free_orders_disabled`, `currency_not_supported`,
    `webhook_signature_invalid` (401), `payload_too_large` (413),
    `domain_taken`, `domain_reserved`, `sandbox_disabled`,
    `order_not_found`.
-   Volledige lifecycle: `docs/PAYMENT_LIFECYCLE.md`.

### Orders en reservations

-   `POST /reservations`
-   `GET /reservations/{reservationId}`
-   `DELETE /reservations/{reservationId}`
-   `POST /orders`
-   `GET /orders`
-   `GET /orders/{orderId}`
-   `POST /orders/{orderId}/cancel`
-   `POST /orders/{orderId}/refund-requests`

Reservation create vereist `Idempotency-Key`. Reservation expiry wordt
door server bepaald; client kan deze niet onbeperkt verlengen.

### Payments

-   `POST /orders/{orderId}/payments`
-   `GET /payments/{paymentId}`
-   `POST /payments/{paymentId}/refunds`
-   `GET /organizations/{organizationId}/payments`
-   `POST /webhooks/payments/{providerKey}`

Payment creation geeft provider checkout URL of client secret terug
volgens PSP-integratie. Ticketuitgifte gebeurt pas na geverifieerde
server-side betaalstatus.

### Tickets

-   `GET /tickets/{ticketId}`
-   `GET /orders/{orderId}/tickets`
-   `POST /tickets/{ticketId}/transfers`
-   `POST /ticket-transfers/{transferId}/accept`
-   `POST /tickets/{ticketId}/revoke`
-   `POST /tickets/{ticketId}/resend`

Ticket token zelf wordt nooit via algemene listing endpoints
blootgesteld.

### Toegangscontrole

-   `POST /access/validate`
-   `POST /access/check-ins`
-   `GET /events/{eventId}/access/summary`
-   `GET /events/{eventId}/access/zones`
-   `POST /scanner-devices/register`
-   `POST /scanner-devices/{deviceId}/manifest`
-   `POST /access/offline-batches`
-   `GET /access/offline-batches/{batchId}`

Online validate/check-in moet atomair zijn. Offline batch ingest is
idempotent per `batch_uuid` en `local_scan_uuid`.

### Finance en rapporten

-   `GET /organizations/{organizationId}/finance/summary`
-   `GET /organizations/{organizationId}/commissions`
-   `GET /organizations/{organizationId}/payouts`
-   `GET /organizations/{organizationId}/invoices`
-   `GET /organizations/{organizationId}/reports/sales`
-   `GET /organizations/{organizationId}/reports/check-ins`
-   `POST /organizations/{organizationId}/reports/exports`

Ledger endpoints zijn read-only voor normale organisatorrollen; geen
vrije journal posting via publieke API.

### Integraties en webhooks

-   `GET /organizations/{organizationId}/integrations`
-   `POST /organizations/{organizationId}/integrations`
-   `POST /organizations/{organizationId}/webhook-endpoints`
-   `PATCH /webhook-endpoints/{endpointId}`
-   `GET /webhook-endpoints/{endpointId}/deliveries`
-   `POST /webhook-deliveries/{deliveryId}/retry` (bevoegde beheerrol)

## 4. Voorraad- en checkoutcontract

Voorbeeld reservation request:

``` json
{
  "event_id": "evt_public_id",
  "items": [
    {
      "ticket_type_id": "tt_public_id",
      "quantity": 2
    }
  ],
  "sales_channel": "organizer_store",
  "promotion_code": "EARLYBIRD"
}
```

Sprint 2-implementatie: `POST /organizations/{organizationId}/reservations`.

- Body: `event_id`, `items[]`, `sales_channel` (de kanaal-key) en
  optioneel `promotion_code` en `access_code`.
- Zonder `Idempotency-Key` volgt `400 idempotency_key_required`.
- Herhaalt de client hetzelfde verzoek, dan volgt `200` met
  `Idempotent-Replayed: true`. Dezelfde sleutel met een andere payload
  geeft `409 idempotency_key_conflict`.
- Andere fouten:

  | Status | Codes |
  | --- | --- |
  | `400` | `idempotency_key_required`, `idempotency_key_invalid` |
  | `403` | `sales_channel_not_allowed` (kanaal past niet bij de actor) |
  | `409` | `inventory_unavailable` (met de tekorten per item), `event_not_on_sale`, `sales_window_closed`, `ticket_type_not_on_sale`, `sales_channel_inactive`, `organization_not_active`, `promotion_exhausted`, `idempotency_key_conflict`, `reservation_not_active` |
  | `422` | `ticket_type_unavailable`, `ticket_type_not_in_channel`, `quantity_below_minimum`, `quantity_above_maximum`, `order_limit_exceeded`, `promotion_invalid`, `validation_failed` |

  `ticket_type_unavailable` geldt ook voor een verborgen type zonder
  geldige toegangscode, zodat het bestaan ervan niet lekt.

- `DELETE` geeft vrij en is idempotent.

Gedrag: - Server valideert eventstatus en verkoopvenster. - Server
berekent prijs, btw en fees; clientbedragen worden genegeerd. - Voorraad
wordt atomair gereserveerd. - Reservation response bevat `expires_at`. -
Onvoldoende voorraad geeft `409 inventory_unavailable`. - Verlopen
reservation kan niet alsnog betaald worden zonder nieuwe geldige
reservation.

## 5. Payment lifecycle contract

``` mermaid
sequenceDiagram
  participant C as Client
  participant A as TicketOS API
  participant P as PSP
  participant W as Webhook handler
  C->>A: Create reservation/order
  A-->>C: Order + reservation
  C->>A: Create payment
  A->>P: Create provider payment
  P-->>A: Provider reference + checkout
  A-->>C: Checkout details
  P->>W: Signed payment webhook
  W->>P: Verify/retrieve status if needed
  W->>A: Idempotent payment transition
  A->>A: Consume reservation + issue tickets
  A-->>C: Order/tickets available
```

Regels: - Browser redirect is nooit bewijs van betaling. - Webhook
signature/authenticity moet worden geverifieerd. - Provider event ID
uniek opslaan. - Webhook verwerking idempotent. - Bij onduidelijke
status provider API raadplegen. - Order/payment transitions via
expliciete state machine. - Duplicate of out-of-order webhooks mogen
geen dubbele tickets of ledger postings veroorzaken.

## 6. Webhookcontract

Voorbeeld payload:

``` json
{
  "id": "evt_01J...",
  "type": "ticket.issued",
  "created_at": "2026-01-15T12:00:00Z",
  "organization_id": "org_01J...",
  "data": {
    "event_id": "event_01J...",
    "order_id": "order_01J...",
    "ticket_ids": ["ticket_01J..."]
  }
}
```

Signing: - HMAC-SHA256 over raw request body met endpoint secret. -
Timestamp opnemen en beperkte replay window toepassen. - Signature
constant-time vergelijken. - Secret per endpoint roteren. - Ontvanger
antwoordt snel met 2xx na duurzame ontvangst; verwerking mag async
gebeuren.

Delivery: - Exponential backoff met jitter. - Maximaal aantal pogingen
configureerbaar. - Dead-letter status na uitputting retries. -
Handmatige retry door bevoegde gebruiker. - Delivery logs bewaren
volgens beleid. - Webhook receiver moet duplicates kunnen verwerken.

Event types: - `event.published` - `event.updated` - `order.created` -
`order.paid` - `order.cancelled` - `payment.succeeded` -
`payment.failed` - `refund.created` - `refund.completed` -
`ticket.issued` - `ticket.transferred` - `ticket.revoked` -
`ticket.checked_in` - `access.conflict_detected` - `payout.paid`

## 7. EventOS-integratiecontract

TicketOS blijft system of record voor tickets, orders en ticketbetaling.
EventOS blijft system of record voor zijn eigen
festival-/cashlessfunctionaliteit.

Mogelijke events: - `ticket.issued` → EventOS maakt/actualiseert externe
bezoekerskoppeling. - `ticket.checked_in` → EventOS ontvangt
toegangsstatus. - `ticket.revoked` / `refund.completed` → EventOS trekt
relevante entitlements in. - `ticket.entitlements.updated` →
VIP/backstage/zone rechten synchroniseren.

Gebruik: - `external_references` voor cross-system IDs; - signed
webhooks voor push; - API lookup voor herstel/reconciliation; -
idempotency op event ID; - versioned payload schema; - geen gedeelde
database.

## 8. HorecaPOS-integratiecontract

HorecaPOS blijft system of record voor kassatransacties, bestellingen en
voorraad in zijn eigen domein. TicketOS blijft system of record voor
tickets en ticketorders.

Use cases: - POS verkoopt ticket via TicketOS API; - POS controleert
event/ticketcatalogus; - POS krijgt order/ticketreferentie terug; -
TicketOS publiceert ticketstatuswijzigingen; - optioneel eventcontext
doorgeven aan POS voor rapportage.

POS mag nooit zelf tickets aanmaken buiten de TicketOS ticket engine om.

## 9. Offline scanner sync contract

Manifest: - scanner vraagt manifest voor toegewezen event/zone; - API
controleert device status, user assignment en event scope; - manifest
krijgt version, `generated_at`, `expires_at` en digitale signature; -
app bewaart manifest veilig lokaal.

Batch upload:

``` json
{
  "batch_uuid": "uuid",
  "event_id": "event_public_id",
  "device_id": "device_public_id",
  "manifest_version": 12,
  "scans": [
    {
      "local_scan_uuid": "uuid",
      "ticket_public_id": "ticket_public_id",
      "scanned_at_device": "2026-01-15T12:10:00Z",
      "local_result": "accepted"
    }
  ]
}
```

Server valideert elk item opnieuw en antwoordt per scan met `accepted`,
`duplicate`, `revoked`, `unknown_ticket`, `manifest_expired` of
`conflict`. Offline acceptance kan achteraf conflicteren; de app moet
dit zichtbaar maken.

## 10. Pagination, filtering en sortering

Gebruik cursor pagination voor grote datasets: - `page[limit]` -
`page[cursor]` - `filter[status]` - `filter[event_id]` -
`sort=-created_at`

Max page size begrenzen. Geen onbeperkte exports via gewone list
endpoints; gebruik async export jobs.

## 11. API-versioning en compatibiliteit

-   `/api/v1` blijft backward-compatible binnen major version.
-   Nieuwe optionele velden mogen worden toegevoegd.
-   Velden niet onverwacht verwijderen of herinterpreteren.
-   Breaking change vereist `/api/v2` en migratieperiode.
-   Webhook schema heeft eigen `schema_version`.
-   Deprecations documenteren met datum en migratiepad.

## 12. Security en privacy

-   Tenantcontext server-side bepalen.
-   Object-level authorization op ieder endpoint.
-   Geen PII in QR, URL tokens of logs.
-   Rate limiting, brute-force bescherming en abuse detection.
-   Secrets nooit teruggeven na creatie.
-   Webhook signing en replay protection.
-   Exports zijn tijdelijk, geautoriseerd en auditbaar.
-   Persoonsgegevens alleen teruggeven wanneer scope en doel dit
    toestaan.
-   API responses minimaliseren; geen interne provider payloads naar
    eindgebruikers lekken.

## 13. OpenAPI en contracttests

-   OpenAPI document in repository (`docs/openapi/ticketos-v1.yaml`).
-   CI valideert OpenAPI syntax.
-   Contracttests voor storefront, organizer, scanner en partner API.
-   Webhook fixture tests inclusief ongeldige signature en replay.
-   Idempotency tests.
-   Cross-tenant access tests.
-   Inventory concurrency tests.
-   API changelog verplicht bij contractwijzigingen.
