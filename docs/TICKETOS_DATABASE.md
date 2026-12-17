# TicketOS --- Datamodel en Databaseontwerp

**Database:** MariaDB / InnoDB\
**Datamodelstijl:** relationeel, tenant-aware, transactioneel\
**Bedragen:** integer minor units + ISO currency code\
**Tijd:** UTC opslaan; timezone van event/organisatie apart bewaren

## 1. Algemene conventies

-   Primaire sleutels: UUID/ULID (bij voorkeur ULID voor
    sorteerbaarheid) of BIGINT intern met niet-raadbare publieke UUID;
    keuze uniform houden.
-   Alle tabellen hebben `created_at`, `updated_at`; soft deletes alleen
    waar functioneel verantwoord.
-   Organisatorgebonden tabellen bevatten `organization_id`.
-   Foreign keys en unieke constraints zijn verplicht waar ze
    invarianten bewaken.
-   Gebruik InnoDB en passende indexes.
-   Geen floating point voor geld.
-   Bewaar datums in UTC; event timezone als IANA timezone string.
-   JSON alleen voor uitbreidbare metadata, niet voor kernrelaties of
    querybare businessvelden.
-   Audit- en financiële records zijn append-only.
-   `organization_id` in een request is nooit autorisatiebewijs.

## 2. Identity en tenancy

### `users`

`id`, `public_id`, `name`, `email`, `email_verified_at`, `password`,
`phone`, `locale`, `status`, `mfa_enabled`, `last_login_at`, timestamps.

Uniek: normalized email, public_id.

### `organizations`

`id`, `public_id`, `name`, `slug`, `legal_name`, `vat_number`,
`company_number`, `billing_email`, `country_code`, `default_locale`,
`timezone`, `status`, `settings_json`, timestamps.

Uniek: slug, public_id.

### `organization_memberships`

`id`, `organization_id`, `user_id`, `status`, `invited_by`, `joined_at`,
timestamps.

Uniek: `(organization_id, user_id)`.

### `roles`

`id`, `organization_id` nullable voor platformrollen, `key`, `name`,
`scope_type`, timestamps.

### `permissions`

`id`, `key`, `description`.

### `role_permissions`

`role_id`, `permission_id`; unique pair.

### `membership_roles`

`membership_id`, `role_id`, `event_id` nullable; scope role assignment
tot organisatie of event.

### `api_credentials`

`id`, `organization_id`, `name`, `key_prefix`, `secret_hash`,
`scopes_json`, `last_used_at`, `expires_at`, `revoked_at`.

Bewaar alleen hash van secret; toon secret één keer bij creatie.

### Sprint 1-aanvullingen (ADR-0011, status Proposed)

De migraties `2026_12_14_000100` t/m `000700` implementeren de tabellen
hierboven met deze aanvullingen:

-   `users`: + `mfa_secret` (versleuteld), `mfa_confirmed_at`,
    `mfa_recovery_codes` (versleuteld; bcrypt-hashes).
-   `organizations`: + `created_by`; `settings_json.security.require_mfa`.
-   `organization_memberships`: + `public_id`, `kind`
    (`staff`/`partner`/`external_seller`).
-   `permissions`: + `scope_type`, `event_scopable`, `staff_only`.
-   `roles`: + `public_id`, `description`, `is_system`; uniek
    `(organization_scope, key)` via de gegenereerde kolom
    `organization_scope` (NULL wordt 0).
-   `membership_roles`: + `assigned_by`; uniek
    `(membership_id, role_id, event_scope)`; `event_id` krijgt een
    foreign key zodra `events` bestaat (Sprint 2).
-   **Nieuw** `user_platform_roles`: `user_id`, `role_id`, `granted_by`;
    uniek paar.
-   **Nieuw** `organization_invitations`: `public_id`, `organization_id`,
    `email`, `kind`, `token_hash` (SHA-256, uniek), `status`,
    `invited_by`, `expires_at`, `accepted_at`/`accepted_by`,
    `revoked_at`/`revoked_by`; plus `organization_invitation_roles`.
-   `api_credentials`: + `public_id`, `rate_limit_per_minute`,
    `created_by`, `rotated_from_id`, `revoked_by`.
-   **Nieuw** `refresh_tokens`: `user_id`, `family_id`, `token_hash`,
    `access_token_id`, `device_name`, `expires_at`, `used_at`,
    `revoked_at`.
-   **Nieuw** `personal_access_tokens` (Laravel Sanctum).
-   **Nieuw** `data_exports`: `public_id`, `organization_id`,
    `requested_by`, `type`, `status`, `storage_path`, `row_count`,
    `completed_at`, `expires_at`.
-   `support_sessions` (§13): + `public_id`, `access_level`,
    `end_reason`.
-   `audit_logs` (§13): + `support_session_id`, `actor_credential_id`;
    foreign key op `organization_id`.

### Sprint 2-aanvullingen (ADR-0012, Accepted)

De migraties `2026_12_16_000100` t/m `000300` implementeren §4, §5 en
een deel van §6 en §7. De afwijkingen en aanvullingen:

-   Alle tijdstippen zijn UTC `DATETIME`; `events.timezone` en
    `venues.timezone` bewaren de IANA-zone.
-   Elke tenantgebonden tabel heeft `organization_id` met een foreign
    key en een `public_id` (ULID) voor de API. Dat geldt voor `venues`,
    `events`, `access_zones`, `ticket_types`, `ticket_price_rules`,
    `sales_channels`, `inventory`, `promotions` en `reservations`.
-   `venues`: + `public_id`, `status`.
-   `events`: + `doors_open_at`, `currency`, `capacity` (optionele
    plafondwaarde over alle ticket types), `max_tickets_per_order`,
    `publish_at`, `cancelled_at`, `created_by`. Statussen: `draft`,
    `scheduled`, `published`, `sales_paused`, `sold_out`, `completed`,
    `cancelled`.
-   `membership_roles.event_id` krijgt nu de foreign key naar `events`,
    voorbereid in Sprint 1.
-   **Nieuw** `ticket_type_localizations` (`ticket_type_id`, `locale`,
    `name`, `description`; uniek paar).
-   `ticket_types`: + `admits` (personen per ticket, voor groep en
    combi), `valid_from`/`valid_until` (dag- en seizoenstickets),
    `visibility`, `access_code_hash` (SHA-256 van de presale-code, nooit
    plaintext), `sort_order`. `tax_rate_id` is uitgesteld (bruto
    prijzen).
-   **Nieuw** `ticket_type_sales_channels` (koppeltabel). Is er geen
    koppeling, dan is het type in alle actieve kanalen te koop.
-   `ticket_price_rules`: + `public_id`, `organization_id`.
    `conditions_json` is uitgesteld.
-   `inventory`: + `organization_id`. Unsigned kolommen plus de
    constraint
    `inventory_quantities_check CHECK (reserved_quantity + sold_quantity <= total_quantity)`.
    `inventory_allocations` is uitgesteld: alle kanalen delen één
    voorraad.
-   `sales_channels`: + `public_id`. Standaardkanalen per organisatie:
    `marketplace`, `organizer_store`, `partner_api`, `box_office`
    (`pos`).
-   `promotions`: + `public_id`, `name`, `currency` (verplicht bij een
    vast bedrag), constraint
    `promotions_usage_check CHECK (usage_limit IS NULL OR usage_count <= usage_limit)`,
    en de koppeltabel `promotion_ticket_types`. `discount_type`:
    `percentage` (basispunten) of `fixed_amount`. `rules_json` is
    uitgesteld. `promotion_redemptions` volgt met orders.
-   `reservations`: + `sales_channel_id`, `promotion_id`, `currency`,
    `subtotal_minor`, `discount_minor`, `total_minor`, `request_hash`,
    `actor_type`, `created_by_user_id`, `api_credential_id`,
    `released_at`/`expired_at`/`converted_at`. `order_id` volgt met
    orders. Indexen `(status, expires_at)` voor de expiry-job en
    `(event_id, status)`.
-   `reservation_items`: + `inventory_id`, `price_rule_id`,
    `description_snapshot`, `discount_minor`, `line_total_minor` (een
    prijssnapshot). Uniek `(reservation_id, ticket_type_id)`.
-   `idempotency_records` is uitgesteld. Reservaties gebruiken de unieke
    sleutel op de rij plus `request_hash` (ADR-0012 §7).

### Sprint 3-aanvullingen (ADR-0013, Proposed)

De migraties `2026_12_17_000100` t/m `000400` implementeren delen van
§3, §6, §7, §8 en §10. Bedragen zijn integer minor units; tijdstippen
UTC. Tenantgebonden tabellen hebben `organization_id` (FK) en een
`public_id` (ULID).

-   **`customers`**: per organisator (`organization_id`, `email`,
    `email_normalized`, `first_name`, `last_name`, `locale`). Uniek
    `(organization_id, email_normalized)`. Geen globaal klantprofiel.
-   **`customer_consents`**: `purpose`, `status`, `source`,
    `policy_version`, `captured_at`, `withdrawn_at`, `evidence_json`
    (geen IP-adres). Marketing-opt-in alleen voor de organisator.
-   **`organization_branding`**: één rij per organisatie
    (`display_name`, `tagline`, `primary_color`, `accent_color`
    `#rrggbb`, `support_email`). Geen vrije HTML/CSS.
-   **`organization_domains`**: `domain` (globaal uniek),
    `verification_token`, `status` (`pending`/`verified`/`failed`),
    `verified_at`, `last_checked_at`, `last_check_result`.
-   **`orders`**: `event_id`, `customer_id`, `sales_channel_id`,
    `reservation_id` (uniek), `promotion_id`, `accepted_payment_id`,
    `order_number` (uniek per organisatie), `status`, `currency`,
    `subtotal/discount/service_fee/tax/total/refunded_minor`, `is_free`,
    `locale`, `access_token_hash` (uniek; SHA-256, nooit plaintext),
    `idempotency_key` (uniek per organisatie) + `request_hash`,
    `buyer_snapshot_json`, `expires_at`, `paid_at`, `expired_at`,
    `cancelled_at`, `refunded_at`.
-   **`order_items`** (snapshot per regel): `description_snapshot`,
    `category_snapshot`, `quantity`, `admits`, `unit_price_minor`,
    `discount_minor`, `service_fee_unit_minor`, `service_fee_minor`,
    `tax_rate_bp`, `service_fee_tax_rate_bp`, `tax_minor`,
    `line_total_minor`. Uniek `(order_id, ticket_type_id)`.
-   **`order_status_history`**: elke statusovergang met `reason` en
    actor. Append-only.
-   **`payment_accounts`**: `organization_id` NULL = platformaccount
    (route A), anders account van de organisator (route B);
    `provider`, `settlement_model`, `mode` (`test`/`live`),
    `provider_account_ref`, `webhook_secret` (versleuteld, nooit in
    responses), `status`.
-   **`payments`**: `order_id`, `payment_account_id`, `provider`,
    `settlement_model`, `attempt` (uniek per order),
    `provider_payment_ref` (uniek per account), `status`,
    `amount_minor`, `refunded_minor` (gereserveerd met conditionele
    UPDATE), `currency`, `checkout_url`, `failure_code`, `paid_at`,
    `failed_at`, `last_synced_at`.
-   **`payment_webhook_events`**: `provider`, `provider_event_id`
    (uniek per provider; NULL bij ongeldige signature),
    `claimed_event_id`, `payment_account_id`, `resource_ref`,
    `signature_valid`, `payload_json`, `processing_status`
    (`received`/`processed`/`ignored`/`failed`/`rejected`), `attempts`,
    `error_code`, `received_at`, `processed_at`.
-   **`refunds`**: `order_id`, `payment_id`, `kind`
    (`order`/`unallocated`), `amount_minor`, `currency`, `reason`,
    `status`, `provider_refund_ref`, `idempotency_key` (uniek per
    organisatie) + `request_hash`, actor, `failure_code`,
    `completed_at`, `failed_at`. Koppeltabel **`refund_tickets`**.
-   **`tickets`**: `event_id`, `order_id`, `order_item_id`,
    `sequence` (uniek `(order_item_id, sequence)`: geen dubbele
    uitgifte), `ticket_number` (uniek per event), `status`
    (`active`/`refunded`/`revoked`), `admits`, `current_token_version`,
    `valid_from`/`valid_until`, `issued_at`, `refunded_at`,
    `revoked_at`. Geen persoonsgegevens in de ticketrij behalve de
    koppeling naar `customer_id`.
-   **`ticket_tokens`**: alleen `token_hash` (SHA-256, uniek) per
    `(ticket_id, version)`, met `revoked_at`. Nooit plaintext.
-   **`ticket_status_history`**: append-only.
-   **`sandbox_psp_payments`**, **`sandbox_psp_refunds`**: interne staat
    van de ingebouwde test-PSP. Geen tenant- of persoonsgegevens; in
    productie ongebruikt.
-   Uitgesteld: `ledger_*`, `invoices`, `payouts`, `commissions`
    (Sprint 5); `ticket_transfers`, `ticket_personalizations` (Sprint 4);
    `customer_addresses`, `promotion_redemptions` (de promotieteller op
    de reservatie volstaat voorlopig).

## 3. Organisatieconfiguratie en branding

### `organization_domains`

`id`, `organization_id`, `domain`, `verification_token_hash`,
`verified_at`, `status`.

Uniek domain.

### `organization_branding`

`id`, `organization_id`, `logo_asset_id`, `primary_color`,
`secondary_color`, `font_key`, `custom_css` (optioneel en sterk
beperkt), `settings_json`.

### `organization_settings`

`id`, `organization_id`, `setting_key`, `setting_value_json`; unique
`(organization_id, setting_key)`.

### `assets`

`id`, `organization_id` nullable, `storage_key`, `original_filename`,
`mime_type`, `size_bytes`, `checksum`, `visibility`, `uploaded_by`.

## 4. Events en locaties

### `venues`

`id`, `organization_id`, `name`, `address_line1`, `address_line2`,
`postal_code`, `city`, `country_code`, `timezone`, `capacity`,
`metadata_json`.

### `events`

`id`, `public_id`, `organization_id`, `venue_id`, `name`, `slug`,
`description`, `starts_at`, `ends_at`, `timezone`, `status`,
`visibility`, `published_at`, `sales_starts_at`, `sales_ends_at`,
`terms_version`, `settings_json`, timestamps.

Uniek: `(organization_id, slug)`, `public_id`.

### `event_localizations`

`id`, `event_id`, `locale`, `name`, `description`, `terms_text`; unique
`(event_id, locale)`.

### `event_staff`

`id`, `event_id`, `user_id`, `membership_id`, `status`, `assigned_by`.

### `access_zones`

`id`, `event_id`, `code`, `name`, `description`, `capacity`,
`is_default`, `status`.

Uniek `(event_id, code)`.

## 5. Ticketcatalogus en voorraad

### `ticket_types`

`id`, `public_id`, `organization_id`, `event_id`, `name`, `code`,
`description`, `category`, `price_minor`, `currency`, `tax_rate_id`,
`capacity`, `max_per_order`, `min_per_order`, `sales_starts_at`,
`sales_ends_at`, `status`, `transfer_allowed`,
`personalization_required`, `settings_json`.

Uniek `(event_id, code)`.

### `ticket_type_zones`

`ticket_type_id`, `access_zone_id`; unique pair.

### `ticket_price_rules`

`id`, `ticket_type_id`, `name`, `price_minor`, `starts_at`, `ends_at`,
`priority`, `conditions_json`, `status`.

### `inventory`

`id`, `ticket_type_id`, `total_quantity`, `reserved_quantity`,
`sold_quantity`, `version`, `updated_at`.

Uniek `ticket_type_id`. Check constraints/transactional services bewaken
`reserved_quantity >= 0`, `sold_quantity >= 0` en
`reserved + sold <= total`.

### `inventory_allocations`

`id`, `inventory_id`, `sales_channel_id`, `allocated_quantity`,
`reserved_quantity`, `sold_quantity`; optioneel wanneer kanaalquota
nodig zijn.

### `sales_channels`

`id`, `organization_id`, `key`, `name`, `channel_type`, `status`,
`settings_json`.

Voorbeelden: marketplace, organizer_store, partner_api, pos.

## 6. Customers, consent en checkout

### `customers`

`id`, `organization_id`, `public_id`, `email`, `email_normalized`,
`first_name`, `last_name`, `phone`, `locale`, `marketing_status`,
`metadata_json`, timestamps.

Uniek waar passend `(organization_id, email_normalized)`; rekening
houden met gedeelde e-mailadressen en privacybeleid.

### `customer_consents`

`id`, `organization_id`, `customer_id`, `purpose`, `status`, `source`,
`policy_version`, `captured_at`, `withdrawn_at`, `evidence_json`.

### `customer_addresses`

`id`, `customer_id`, `type`, adresvelden, `country_code`.

### `promotions`

`id`, `organization_id`, `event_id` nullable, `code`, `discount_type`,
`discount_value`, `starts_at`, `ends_at`, `usage_limit`, `usage_count`,
`status`, `rules_json`.

Uniek `(organization_id, code)` indien code organisatiebreed uniek moet
zijn.

### `promotion_redemptions`

`id`, `promotion_id`, `order_id`, `customer_id`, `discount_minor`,
`redeemed_at`.

## 7. Orders en reservaties

### `orders`

`id`, `public_id`, `organization_id`, `event_id`, `customer_id`,
`sales_channel_id`, `order_number`, `status`, `currency`,
`subtotal_minor`, `discount_minor`, `service_fee_minor`, `tax_minor`,
`total_minor`, `billing_snapshot_json`, `expires_at`, `paid_at`,
`cancelled_at`, timestamps.

Uniek `(organization_id, order_number)` en `public_id`.

### `order_items`

`id`, `order_id`, `ticket_type_id`, `description_snapshot`, `quantity`,
`unit_price_minor`, `discount_minor`, `tax_minor`, `line_total_minor`,
`price_rule_id`, `metadata_json`.

Bewaar prijs-/belasting-snapshot zodat latere prijswijzigingen
historische orders niet wijzigen.

### `reservations`

`id`, `public_id`, `organization_id`, `event_id`, `order_id` nullable,
`status`, `expires_at`, `idempotency_key`, timestamps.

Uniek `(organization_id, idempotency_key)`.

### `reservation_items`

`id`, `reservation_id`, `ticket_type_id`, `quantity`,
`unit_price_minor`.

### `idempotency_records`

`id`, `scope`, `idempotency_key`, `request_hash`, `response_code`,
`response_json`, `expires_at`, timestamps.

Uniek `(scope, idempotency_key)`.

## 8. Tickets en transfers

### `tickets`

`id`, `public_id`, `organization_id`, `event_id`, `order_item_id`,
`ticket_type_id`, `customer_id`, `ticket_number`, `status`, `issued_at`,
`valid_from`, `valid_until`, `current_token_version`, `checked_in_at`,
`metadata_json`.

Uniek `public_id`, `(event_id, ticket_number)`.

### `ticket_tokens`

`id`, `ticket_id`, `token_hash`, `version`, `issued_at`, `revoked_at`,
`expires_at`.

Uniek `token_hash`, `(ticket_id, version)`.

Bewaar bij voorkeur tokenhash; plaintext token alleen kortstondig bij
uitgifte.

### `ticket_transfers`

`id`, `ticket_id`, `from_customer_id`, `to_customer_id`, `status`,
`transfer_code_hash`, `created_at`, `accepted_at`, `cancelled_at`.

### `ticket_personalizations`

`id`, `ticket_id`, `field_key`, `field_value_encrypted`, `updated_at`.

### `ticket_status_history`

`id`, `ticket_id`, `from_status`, `to_status`, `reason`,
`actor_user_id`, `created_at`.

## 9. Toegangscontrole en mobiele toestellen

### `scanner_devices`

`id`, `organization_id`, `event_id` nullable, `device_public_id`,
`device_name`, `platform`, `public_key`, `status`, `last_seen_at`,
`registered_by`.

### `scanner_assignments`

`id`, `scanner_device_id`, `event_id`, `access_zone_id` nullable,
`assigned_user_id`, `valid_from`, `valid_until`, `status`.

### `check_ins`

`id`, `organization_id`, `event_id`, `ticket_id`, `scanner_device_id`,
`user_id`, `access_zone_id`, `gate_code`, `result`, `scanned_at`,
`server_received_at`, `offline_batch_id` nullable, `idempotency_key`.

Index op `(event_id, ticket_id, result)`; unieke idempotency key per
device/event. De online check-in moet via transactionele statuscontrole
slechts één succesvolle check-in toelaten.

### `offline_manifests`

`id`, `event_id`, `scanner_device_id`, `manifest_version`,
`generated_at`, `expires_at`, `signature`, `storage_key`, `status`.

### `offline_scan_batches`

`id`, `event_id`, `scanner_device_id`, `batch_uuid`, `received_at`,
`sync_status`, `conflict_count`.

### `offline_scan_items`

`id`, `batch_id`, `local_scan_uuid`, `ticket_public_id`, `local_result`,
`scanned_at_device`, `server_result`, `conflict_code`.

## 10. Payments en PSP

### `payment_providers`

`id`, `key`, `name`, `status`, `capabilities_json`.

### `payment_accounts`

`id`, `organization_id` nullable, `provider_id`, `provider_account_ref`,
`settlement_model`, `status`, `configuration_secret_ref`,
`onboarding_status`.

Geen secrets of volledige PSP credentials in plaintext opslaan.

### `payments`

`id`, `public_id`, `organization_id`, `order_id`, `payment_account_id`,
`provider_payment_ref`, `status`, `amount_minor`, `currency`,
`idempotency_key`, `authorized_at`, `captured_at`, `failed_at`,
`metadata_json`.

Uniek `(payment_account_id, provider_payment_ref)` en idempotency scope.

### `payment_attempts`

`id`, `payment_id`, `attempt_number`, `status`, `provider_reference`,
`failure_code`, `started_at`, `completed_at`.

### `payment_webhook_events`

`id`, `provider_id`, `provider_event_id`, `payment_id` nullable,
`signature_valid`, `payload_json`, `received_at`, `processed_at`,
`processing_status`, `error_message`.

Uniek `(provider_id, provider_event_id)`.

### `refunds`

`id`, `payment_id`, `order_id`, `amount_minor`, `currency`, `reason`,
`status`, `provider_refund_ref`, `idempotency_key`, `requested_by`,
`completed_at`.

## 11. Finance en ledger

### `financial_accounts`

`id`, `organization_id` nullable, `account_code`, `name`,
`account_type`, `currency`, `status`.

### `journal_entries`

`id`, `organization_id` nullable, `source_type`, `source_id`,
`entry_number`, `currency`, `description`, `posted_at`,
`reversal_of_id`, `created_by`.

### `journal_lines`

`id`, `journal_entry_id`, `financial_account_id`, `debit_minor`,
`credit_minor`, `currency`, `organization_id` nullable, `event_id`
nullable.

Per journal entry en currency geldt: som debet = som credit. Posting via
één transactionele service; entries na posting immutable.

### `commissions`

`id`, `organization_id`, `order_id`, `calculation_basis_minor`,
`rate_basis_points`, `amount_minor`, `status`.

### `fee_rules`

`id`, `organization_id` nullable, `fee_type`, `calculation_type`,
`value`, `currency`, `effective_from`, `effective_until`, `status`.

### `payouts`

`id`, `organization_id`, `payment_account_id`, `amount_minor`,
`currency`, `status`, `provider_payout_ref`, `scheduled_at`, `paid_at`.

### `payout_items`

`id`, `payout_id`, `journal_entry_id`, `amount_minor`, `item_type`.

### `settlements`

`id`, `payment_account_id`, `provider_settlement_ref`, `currency`,
`gross_minor`, `fees_minor`, `net_minor`, `settled_at`, `status`.

### `reconciliations`

`id`, `provider_id`, `payment_account_id`, `period_start`, `period_end`,
`status`, `matched_count`, `unmatched_count`, `report_storage_key`,
`completed_at`.

## 12. Tax en facturatie

### `tax_rates`

`id`, `country_code`, `tax_code`, `rate_basis_points`, `description`,
`valid_from`, `valid_until`, `status`.

### `invoices`

`id`, `organization_id`, `order_id` nullable, `invoice_number`,
`invoice_type`, `customer_snapshot_json`, `currency`, `net_minor`,
`tax_minor`, `gross_minor`, `issued_at`, `status`, `pdf_asset_id`.

### `invoice_lines`

`id`, `invoice_id`, `description`, `quantity`, `unit_price_minor`,
`tax_rate_id`, `tax_minor`, `line_total_minor`.

### `credit_notes`

`id`, `invoice_id`, `credit_note_number`, `amount_minor`, `reason`,
`issued_at`, `status`.

### `tax_reports`

`id`, `organization_id`, `period_start`, `period_end`, `country_code`,
`status`, `storage_key`, `generated_at`.

Fiscale regels moeten per jurisdictie worden gevalideerd. Tabellen
bieden configuratie, maar zijn geen vervanging voor juridisch/fiscaal
advies.

## 13. Integraties, webhooks en audit

### `integrations`

`id`, `organization_id`, `integration_type`, `name`, `status`,
`configuration_json`, `secret_ref`.

### `webhook_endpoints`

`id`, `organization_id` nullable, `url`, `secret_ref`,
`event_types_json`, `status`, `created_by`.

### `webhook_deliveries`

`id`, `webhook_endpoint_id`, `event_id`, `payload_json`,
`attempt_count`, `next_attempt_at`, `delivered_at`, `response_code`,
`status`.

### `integration_events`

`id`, `organization_id`, `source_system`, `external_event_id`,
`event_type`, `payload_json`, `received_at`, `processed_at`, `status`.

### `external_references`

`id`, `organization_id`, `entity_type`, `entity_id`, `external_system`,
`external_id`.

Uniek `(organization_id, entity_type, external_system, external_id)`.

### `audit_logs`

`id`, `organization_id` nullable, `actor_user_id`, `actor_type`,
`action`, `target_type`, `target_id`, `reason`, `before_json`,
`after_json`, `ip_address`, `user_agent`, `correlation_id`,
`created_at`.

Auditlogs zijn append-only en toegang is beperkt.

### `support_sessions`

`id`, `operator_user_id`, `organization_id`, `reason`, `started_at`,
`expires_at`, `ended_at`, `ip_address`, `device_fingerprint`, `status`.

## 14. Subscriptions en platformbeheer

### `plans`

`id`, `key`, `name`, `billing_interval`, `base_price_minor`, `currency`,
`limits_json`, `features_json`, `status`.

### `organization_subscriptions`

`id`, `organization_id`, `plan_id`, `status`, `starts_at`, `ends_at`,
`trial_ends_at`, `external_billing_ref`.

### `subscription_usage`

`id`, `organization_id`, `metric_key`, `period_start`, `period_end`,
`quantity`.

### `platform_invoices`

`id`, `organization_id`, `subscription_id`, `invoice_number`,
`amount_minor`, `currency`, `status`, `issued_at`.

## 15. Relatieoverzicht

``` mermaid
erDiagram
  ORGANIZATIONS ||--o{ ORGANIZATION_MEMBERSHIPS : has
  USERS ||--o{ ORGANIZATION_MEMBERSHIPS : joins
  ORGANIZATIONS ||--o{ EVENTS : owns
  EVENTS ||--o{ TICKET_TYPES : offers
  TICKET_TYPES ||--|| INVENTORY : controls
  EVENTS ||--o{ ACCESS_ZONES : defines
  TICKET_TYPES }o--o{ ACCESS_ZONES : grants
  ORGANIZATIONS ||--o{ CUSTOMERS : manages
  CUSTOMERS ||--o{ ORDERS : places
  EVENTS ||--o{ ORDERS : receives
  ORDERS ||--o{ ORDER_ITEMS : contains
  ORDERS ||--o{ RESERVATIONS : reserves
  ORDER_ITEMS ||--o{ TICKETS : issues
  TICKETS ||--o{ TICKET_TOKENS : has
  TICKETS ||--o{ CHECK_INS : records
  ORDERS ||--o{ PAYMENTS : paid_by
  PAYMENTS ||--o{ REFUNDS : refunded_by
  JOURNAL_ENTRIES ||--o{ JOURNAL_LINES : contains
  ORGANIZATIONS ||--o{ PAYOUTS : receives
```

## 16. Kritieke constraints en indexen

-   `inventory.ticket_type_id` unique.
-   `events (organization_id, slug)` unique.
-   `ticket_types (event_id, code)` unique.
-   `orders (organization_id, order_number)` unique.
-   `reservations (organization_id, idempotency_key)` unique.
-   `payment_webhook_events (provider_id, provider_event_id)` unique.
-   `ticket_tokens.token_hash` unique.
-   `external_references` unique per tenant/entity/system/reference.
-   Index alle foreign keys en veelgebruikte filters: `organization_id`,
    `event_id`, `status`, `created_at`.
-   Check constraints voor positieve aantallen en niet-negatieve
    bedragen waar MariaDB-versie dit afdwingt; businessinvarianten
    aanvullend in transacties bewaken.

## 17. Migratie- en seedstrategie

-   Elke schemawijziging via Laravel migration.
-   Geen handmatige productiedatabasewijzigingen.
-   Seeders uitsluitend voor rollen/permissies, testdata en expliciet
    goedgekeurde basisconfiguratie.
-   Productiesecrets nooit in seeders.
-   Migraties backward-compatible uitvoeren waar mogelijk: expand →
    migrate data → contract.
-   Grote tabellen online/indexering zorgvuldig plannen.
-   Tests voor tenant isolation, FK-integriteit, ledger balancing en
    inventory invariants.

## 18. Implementatievolgorde

1.  users, organizations, memberships, roles, permissions;
2.  events, venues, zones;
3.  ticket_types, inventory, sales_channels;
4.  customers, orders, reservations, order_items;
5.  tickets, tokens, status history;
6.  payment providers, accounts, payments, webhooks, refunds;
7.  ledger, fees, commissions, payouts, reconciliations;
8.  scanners, check-ins, offline manifests/batches;
9.  tax, invoices, credit notes;
10. integrations, audit, support, subscriptions.

Dit document beschrijft het logische volledige model. De concrete
Laravel migrations mogen gefaseerd worden aangemaakt; niet alle tabellen
hoeven in Sprint 0 te bestaan.
