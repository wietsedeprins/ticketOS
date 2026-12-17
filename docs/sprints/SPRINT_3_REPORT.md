# Sprint 3 — Storefront, Checkout & Payments: rapport

**Doel:** marketplace en organisatorwebshops met betrouwbare order- en
betalingsverwerking.

**Branch:** `claude/zealous-cerf-2dbawz` (basis: `main` na Sprint 2,
wietsedeprins/ticketOS#16).

**Kernbeslissing:** ADR-0013 (*Proposed*), met 4 open punten voor de
producteigenaar (§10).

**Belangrijk:** er is **geen echte PSP** gekoppeld. Er is geen enkele
echte betaling, terugbetaling of payout uitgevoerd, en de live-modus is
technisch geblokkeerd. Alle geldstromen lopen via een ingebouwde
sandbox-PSP.

Begeleidende documenten:

| Document | Inhoud |
|---|---|
| [`docs/adr/0013-storefront-checkout-and-payments.md`](../adr/0013-storefront-checkout-and-payments.md) | architectuurbeslissingen |
| [`docs/PAYMENT_LIFECYCLE.md`](../PAYMENT_LIFECYCLE.md) | statusmachines voor order, betaling, refund, webhook en ticket |
| [`docs/PSP_LEGAL_DEPENDENCIES.md`](../PSP_LEGAL_DEPENDENCIES.md) | wat juridisch en contractueel nog beslist moet worden |
| [`docs/DNS_TLS.md`](../DNS_TLS.md) | eigen domeinen, DNS-verificatie en TLS |
| [`SPRINT_3_LOCAL_TESTING.md`](SPRINT_3_LOCAL_TESTING.md) | stap-voor-stap testplan in Docker |

## 1. Uitgangssituatie en plan

**Bestond al (Sprint 0–2):**

- identiteit, organisaties en RBAC;
- tenantcontext, API-keys en supportmodus;
- events en ticketcatalogus;
- één gedeelde voorraad met atomaire reservaties, idempotency en expiry
  (ADR-0012).

**Plan voor deze sprint:**

1. Bouw bovenop de bestaande reservatie-engine. Er komt geen tweede
   voorraadpad.
2. Voeg vijf modules toe:
   - `Orders`: checkout, snapshots, status;
   - `Payments`: PSP-abstractie, sandbox, webhooks, refunds;
   - `Tickets`: uitgifte, QR-tokens, pdf, mail;
   - `Customers`;
   - `Storefront`: catalogus, branding, domeinen.
3. Laat de PSP-status altijd server-side ophalen (`retrievePayment`). Een
   webhook is alleen een signaal, de redirect is niets.
4. Gebruik een vaste lockvolgorde (order → payment → refund → reservation
   → event → inventory → promotion) tegen deadlocks.
5. Test met echte parallelle processen tegen MariaDB, niet met mocks.

**Risico's vooraf** en hoe ze zijn opgevangen:

| Risico | Opvang |
|---|---|
| dubbele ticketuitgifte | lock op de order plus een unieke index op ticketnummers en tokens |
| webhook vóór commit | de webhook wordt pas na de commit gedispatcht |
| out-of-order events | monotone statusrangorde; `paid` wint |
| een te late betaling | eerst de reservatie terugwinnen, anders een automatische refund |
| klantengelden vasthouden zonder juridische structuur | live-modus geblokkeerd met `allow_live=false` |

## 2. Opgeleverde features

### 2.1 Storefront en marketplace

- **Publieke API** onder `/api/v1/storefront`:
  - eventlijst (marketplace), organisatorwebshop en eventdetail;
  - checkout;
  - orderstatus, opnieuw betalen en ticket-pdf;
  - domeinresolutie en een TLS-allowlist voor on-demand certificaten.
- **Prijzen komen uitsluitend van de server.** Beschikbaarheid wordt
  getoond in drie emmers (`available`, `limited`, `sold_out`), nooit als
  exacte voorraad.
- **Vue-storefront** (`apps/storefront`): marketplace, webshop
  `/o/:org`, eventpagina `/o/:org/e/:event` met ticketselectie en
  checkout, en een order-/returnpagina die de status pollt.
- **Branding:** kleuren, tagline en supportadres via CSS-variabelen. De
  kleuren worden server-side gevalideerd als `#rrggbb`.
- **Eigen domein:**
  - de organisator voegt een domein toe en krijgt een TXT-record
    `_ticketos.<domein>` met de waarde `ticketos-verify=<token>`;
  - `ticketos:domains-verify` controleert dat;
  - pas daarna serveert de storefront het domein en geeft de
    TLS-allowlist het vrij;
  - platformhosts kunnen niet geclaimd worden;
  - details in `docs/DNS_TLS.md`.
- **i18n:** NL/FR/EN voor alle nieuwe teksten, in de frontend en in de
  backendmeldingen.

### 2.2 Winkelwagen, orders en snapshots

- `POST /storefront/checkout` doet drie dingen in één verzoek:
  reservatie (bestaande engine), order, en daarna — buiten de
  DB-transactie — de PSP-betaling.
- **Idempotency:** de checkout vereist een UUID-key. Dezelfde key met
  dezelfde payload geeft dezelfde order terug (`200`,
  `Idempotent-Replayed: true`). Een andere payload geeft
  `409 idempotency_key_conflict`.
- **Snapshots per orderregel:** omschrijving, categorie, eenheidsprijs,
  korting, servicekosten, btw-tarieven (basispunten), btw-bedrag en
  regeltotaal. Op de order zelf komt een snapshot van valuta,
  betaalroute en settlementmodel.
- **Btw en kosten:**
  - geconfigureerd per organisatie via `commerce-settings`;
  - platformdefaults via env, niets hardcoded;
  - btw is inbegrepen en wordt per regel berekend met integer-afronding;
  - alle bedragen zijn integer minor units.
- **Ordertoegang voor de koper:**
  - een HMAC-token, als hash opgeslagen in `orders.access_token_hash`;
  - meegestuurd als `X-Order-Token`;
  - door de storefront bewaard in `sessionStorage`, niet in localStorage.
- **Ordernummers:** `TO-XXXXXXXX`, uniek.

### 2.3 PSP-abstractie, sandbox en betaalroutes

- **Interface `PaymentProvider`:**
  - `createPayment`, `retrievePayment`, `cancelPayment`;
  - `createRefund`, `retrieveRefund`;
  - `webhookAccountRef`, `verifyWebhook`.

  Een echte PSP toevoegen is een nieuwe implementatie. De businesslogica
  verandert niet.
- **Sandbox-PSP:**
  - een eigen hosted betaalpagina (`/sandbox-psp/checkout/{ref}`, met
    CSRF-bescherming);
  - uitkomsten paid / failed / canceled / pending;
  - expiry van onbetaalde betalingen;
  - asynchrone refunds;
  - ondertekende webhooks via de queue;
  - het commando `ticketos:sandbox-psp`.
- **Betaalroutes:**
  - **A**: TicketOS-platformaccount (`organization_id` NULL);
  - **B**: eigen account van de organisator.

  De route is configureerbaar per organisatie. Accounts in `live`-modus
  worden geweigerd zolang `allow_live=false`. Webhookgeheimen worden
  versleuteld opgeslagen en nooit teruggegeven.
- **Geen actief account op de route?** De checkout geeft wel `201` met
  `payment_error=payment_method_unavailable`. Er worden geen tickets
  uitgegeven en de reservatie verloopt vanzelf.

### 2.4 Webhooks en statusverwerking

- **Endpoint:** `POST /api/v1/webhooks/payments/{provider}`.
- **Controles bij ontvangst:**
  - een maximale body van 64 KB;
  - de handtekening `X-Sandbox-Signature: t=…,v1=HMAC-SHA256`;
  - een tijdstolerantie van 300 seconden;
  - een eigen rate limit.
- **Ongeldige handtekening:** het event wordt opgeslagen als `rejected`,
  *zonder* `provider_event_id`, en beantwoord met `401`. Een vervalst
  verzoek kan zo het echte event-id niet blokkeren.
- **Duplicaten:** een unieke index op (provider, `provider_event_id`).
  Een duplicaat krijgt `200 {"duplicate":true}` en wordt niet opnieuw
  verwerkt.
- **Verwerking:**
  - via een job (`ProcessPaymentWebhook`, 8 pogingen met backoff);
  - haalt de echte status altijd op bij de PSP;
  - is monotoon: een `pending` na `paid` verandert niets.
- **Vangnetten (scheduler, elke minuut):**
  - `ticketos:payments-sync`: status ophalen voor betalingen en refunds
    zonder webhook;
  - `ticketos:orders-expire`: onbetaalde orders laten vervallen,
    voorraad vrijgeven en de PSP-betaling annuleren.
- **Late of dubbele betaling:** eerst de reservatie terugwinnen als er nog
  voorraad is. Anders volgt een automatische *unallocated refund* en
  worden er geen tickets uitgegeven.

### 2.5 Ticketuitgifte, QR, pdf en e-mail

- **Wanneer:** alleen na een door de server bevestigde betaling (`paid`)
  of bij een expliciet toegestane gratis order
  (`TICKETOS_FREE_ORDERS_ENABLED`).
- **Exact één keer**, onder een order-lock en met unieke ticketnummers.
- **QR-token:**
  - `T1.` + base64url(HMAC);
  - bevat geen persoonsgegevens;
  - alleen de hash wordt opgeslagen;
  - de sleutel komt uit `TICKETOS_TICKET_TOKEN_KEY`. Lokaal is die
    afgeleid van APP_KEY, met een waarschuwing.
- **Pdf:** een eigen minimale pdf-generator, zonder extra dependency.
  Opvraagbaar via een tijdelijk ondertekende URL (30 minuten).
- **Bevestigingsmail:** via de queue, met de pdf als bijlage, in de taal
  van de order. Opnieuw versturen kan vanuit het portaal.

### 2.6 Annulering en refunds

- **Refunds** via `POST /organizations/{org}/orders/{order}/refunds`.
  Drie varianten:
  - per ticket: het ticketbedrag plus het aandeel in de kosten;
  - per bedrag;
  - zonder parameters: het resterende saldo.
- **Waarborgen:**
  - een Idempotency-Key is verplicht;
  - onder een lock: het totaal kan het betaalde bedrag nooit
    overschrijden (`refund_exceeds_balance`);
  - de PSP-call gebeurt buiten de transactie;
  - een mislukte refund kan opnieuw geprobeerd worden
    (`refunds/{refund}/retry`).
- **Tickets:** worden pas `refunded` na bevestiging door de PSP. Bij een
  volledige terugbetaling wordt de order `refunded`, bij een gedeeltelijke
  `partially_refunded`.
- **Annuleren:**
  - een onbetaalde order: voorraad vrij en PSP-betaling geannuleerd;
  - een betaalde order: volledige refund en de tickets worden ongeldig.
- **Rechten:**
  - refunds vragen `finance.manage`;
  - een betaalde order annuleren vraagt `orders.manage` én
    `finance.manage`;
  - een supportsessie heeft geen order- of financiële rechten.

### 2.7 Organisatorportaal

- Nieuw tabblad **Bestellingen** (`apps/organizer`, permissie
  `orders.view`):
  - lijst met statusfilter;
  - detail met regels, betalingen, terugbetalingen, tickets en historiek;
  - gedeeltelijke en volledige terugbetaling;
  - annuleren;
  - bevestiging opnieuw sturen.
- Knoppen verschijnen alleen bij het juiste recht. De backend blijft
  autoritatief.
- Beheer-API's voor branding, domeinen, `commerce-settings` en
  sandbox-betaalaccounts bestaan en zijn getest. Er is nog **geen
  portaal-UI** voor (§10).

### 2.8 Demo-data

`DemoCommerceSeeder` (idempotent, synthetisch):

- het platform-sandboxaccount;
- organisatie A op route A, met branding en demowaarden voor btw en
  kosten;
- organisatie B op route B met een eigen sandboxaccount.

### 2.9 Fix tijdens de fresh-clone-verificatie

De checkout weigerde een Idempotency-Key die geen UUID is, met de melding
van de reservatie-API ("8 tot 128 letters…"). Dat was misleidend.

- Er is nu een eigen melding in NL/FR/EN
  (`orders.errors.idempotency_key_not_uuid`).
- Een regressietest is toegevoegd:
  `test_checkout_requires_a_uuid_idempotency_key_and_says_so`.

## 3. Belangrijkste nieuwe en gewijzigde bestanden

In totaal 177 bestanden gewijzigd t.o.v. `origin/main`, plus deze
afronding.

**Backend-domein**

| Map | Bestanden |
|---|---|
| `backend/app/Domain/Orders/` | `CheckoutService`, `OrderPricing`, `OrderAccessTokens`, `OrderAdministration`, `OrderLocks`, `OrderHistory`, `OrderNotifier`, modellen `Order`/`OrderItem`/`OrderStatusHistory` |
| `backend/app/Domain/Payments/` | `Contracts/PaymentProvider`, `Services/OrderPayments`, `RefundService`, `OrderCancellation`, `WebhookIngestor`, `PaymentAccountResolver`, `CommerceSettingsService`, `Jobs/ProcessPaymentWebhook`, de volledige `Sandbox/` |
| `backend/app/Domain/Tickets/` | `TicketIssuer`, `TicketTokens`, `TicketPdfRenderer`, `PdfDocument`, `OrderConfirmationNotification` |
| `backend/app/Domain/Storefront/` | `StorefrontCatalog`, `BrandingService`, `DomainService`, `DnsTxtResolver` |
| `backend/app/Domain/Customers/` | `Customer`, `CustomerConsent`, `CustomerService` |
| `backend/app/Support/Money/Money.php` | geldrekenen in minor units |

**Backend-HTTP, commando's en contract**

| Map of bestand | Inhoud |
|---|---|
| `backend/app/Http/Controllers/Api/V1/{Storefront,Commerce,Payments}/`, `Web/SandboxCheckoutController.php` | controllers |
| `backend/app/Http/Requests/` | requests |
| `backend/app/Http/Resources/` | resources |
| `backend/app/Policies/` | `Order`, `Refund`, `PaymentAccount`, `OrganizationBranding`, `OrganizationDomain` |
| `backend/app/Console/Commands/` | `ExpireOrders`, `SyncPayments`, `SandboxPsp`, `SetupSandboxPayments`, `VerifyDomains` |
| `backend/routes/api/v1.php`, `routes/web.php`, `routes/console.php` | routes en planning |
| `backend/openapi/v1.yaml` | alle nieuwe endpoints en schema's |

**Frontend**

| Map | Bestanden |
|---|---|
| `apps/storefront/src/` | `pages/{Marketplace,Store,Event,Order}Page.vue`, `components/EventCard.vue`, `branding.ts`, `orderTokens.ts`, `router.ts`, `api.ts` |
| `apps/organizer/src/components/OrdersPanel.vue` | tabblad Bestellingen |
| `packages/shared/src/` | DTO's en i18n |

**Tests**

| Map | Bestanden |
|---|---|
| `backend/tests/Feature/Commerce/` | 7 bestanden |
| `backend/tests/Unit/Commerce/` | 3 bestanden |
| `backend/tests/Feature/Concurrency/` | `ParallelPaymentTest.php` en `tests/Concurrency/payment-worker.php` |
| `apps/storefront/tests/` | 3 testbestanden plus `helpers.ts` |
| `apps/organizer/tests/OrdersPanel.test.ts` | ordersportaal |

**Documentatie**

- ADR-0013, `PAYMENT_LIFECYCLE.md`, `PSP_LEGAL_DEPENDENCIES.md` en
  `DNS_TLS.md`;
- aanvullingen in `TICKETOS_DATABASE.md`, `TICKETOS_API.md`,
  `ROLE_PERMISSION_MATRIX.md` en `TENANT_SECURITY_REPORT.md`;
- `CHANGELOG.md`, dit rapport en `SPRINT_3_LOCAL_TESTING.md`.

**Config:** `backend/.env.example` (Sprint 3-blok) en
`backend/phpunit.xml`.

## 4. Migraties

| Migratie | Tabellen |
|---|---|
| `2026_12_17_000100_create_storefront_and_customer_tables` | `organization_branding`, `organization_domains`, `customers`, `customer_consents` |
| `2026_12_17_000200_create_orders_tables` | `orders`, `order_items`, `order_status_history` |
| `2026_12_17_000300_create_payments_tables` | `payment_accounts`, `payments`, `payment_webhook_events`, `refunds`, `refund_tickets`, `sandbox_psp_payments`, `sandbox_psp_refunds` |
| `2026_12_17_000400_create_tickets_tables` | `tickets`, `ticket_tokens`, `ticket_status_history` |

Alle tenantgebonden tabellen hebben een `organization_id` met foreign
key. Er zijn unieke indexen op:

- (provider, `provider_event_id`);
- ordernummer;
- ticketnummer;
- tokenhash;
- idempotency-keys per scope.

Alle bedragen zijn integer minor units en alle tijden zijn UTC. De
migraties zijn alleen additief.

## 5. Testresultaten

Alle commando's zijn echt uitgevoerd. **Omgeving:** de Docker Compose
stack in de cloud-sandbox (Linux, PHP 8.4 in de container, MariaDB en
Redis uit de stack).

| # | Commando | Waar | Exitcode | Resultaat |
|---|---|---|---|---|
| 1 | `docker compose exec -T app php artisan test` | fresh clone (`a5851ae` + fix) | 0 | **370 passed** (4365 assertions), 55,3 s |
| 2 | `docker compose exec -T app php artisan test --group=concurrency` | fresh clone | 0 | **9 passed** (1176 assertions), 29,7 s |
| 3 | `docker compose exec -T app php artisan test tests/Feature/Concurrency/ParallelPaymentTest.php` | fresh clone | 0 | **3 passed** (218 assertions) |
| 4 | `docker compose exec -T app php artisan test tests/Feature/Commerce/PaymentEdgeCasesTest.php` | fresh clone | 0 | 13 passed (81 assertions), inclusief de nieuwe UUID-test |
| 5 | `docker compose exec -T frontend npm run check` | fresh clone | 0 | lint, typecheck, tests (shared 45, storefront 12, organizer 13, platform 4) en 3 builds |
| 6 | `php vendor/bin/pint --test` | hoofdcheckout, host-PHP | 0 | geen stijlfouten |
| 7 | `npx --yes @redocly/cli@2.91.0 lint backend/openapi/v1.yaml` | hoofdcheckout | 0 | valid; 2 bestaande warnings, niet nieuw |
| 8 | Handmatige curl-E2E volgens `SPRINT_3_LOCAL_TESTING.md` §7 | fresh clone | — | alle verwachte resultaten gehaald (§5.3) |
| 9 | Playwright-browser-E2E: storefront-aankoop en portaal-refund | fresh clone | 0 | geslaagd (§5.3) |

### 5.1 Gevraagde scenario's en waar ze getest worden

| Scenario | Test |
|---|---|
| success | `PaymentLifecycleTest::successful_payment_issues_tickets_once_after_the_webhook` |
| failure | `failed_payment_issues_nothing_and_can_be_retried` |
| pending | `pending_payment_issues_nothing_until_it_is_paid` |
| timeout | `PaymentEdgeCasesTest::provider_timeout_keeps_order_and_retry_starts_payment` |
| expired reservation | `unpaid_order_expires_releases_stock_and_cancels_the_psp_payment`, `payment_after_reservation_expiry_is_accepted_when_stock_is_left`, `payment_after_expiry_without_stock_is_refunded_automatically` |
| retry | `failed_payment_…can_be_retried`, `checkout_retry_with_same_key_returns_same_order`, `WebhookProcessingRetryTest` (mislukte verwerking wordt herhaald en geeft één uitgifte) |
| duplicate webhook | `duplicate_webhook_does_not_issue_twice` + parallel: 30 identieke webhooks |
| invalid signature | `invalid_signature_is_rejected_and_does_not_block_the_real_event` |
| out-of-order webhook | `out_of_order_webhooks_converge_on_paid` |
| geen ticket bij onbevestigde betaling | `browser_return_without_payment_gives_no_ticket`, `pending_…`, `missing_payment_account_refuses_payment_but_never_issues` |
| geen dubbele uitgifte | parallel: 40 gemengde webhooks en syncs → 1 uitgifte; `second_successful_payment_is_refunded_and_issues_nothing_extra` |
| prijs- en kortingsmanipulatie | `client_cannot_set_prices_totals_or_fees`, `discount_cannot_be_forged_and_invalid_codes_are_refused` |
| volledige sandboxrefund | `RefundAndCancelTest::full_sandbox_refund`, `cancel_paid_order_refunds_everything_once` |
| gedeeltelijke sandboxrefund | `partial_refund_by_ticket_then_by_amount` + parallel: 30 refunds op € 50 → 5 geslaagd |
| tenantisolatie | `CommerceTenantIsolationTest` (9 tests: lezen, schrijven, listings, API-keys, routes, ordertoken, pdf-handtekening, domeinen, secrets) |
| rechten | `permissions_for_refund_and_cancel`, `api_key_can_read_but_not_refund` |

### 5.2 Concurrency (echte parallelle processen)

`ParallelPaymentTest` start echte PHP-processen tegen MariaDB
`ticketos_testing`:

| Scenario | Resultaat |
|---|---|
| 30 identieke webhooks tegelijk | 1 geaccepteerd, 29 duplicaat, 2 tickets |
| 40 gemengde webhook- en status-syncprocessen | precies één uitgifte |
| 30 gelijktijdige refunds van 1000 op een betaling van 5000 | 5 geslaagd, 25 `refund_exceeds_balance`; som = 5000 |

### 5.3 Fresh-clone-verificatie van het testplan

Werkwijze:

- een verse `git clone` van de branch;
- `cp backend/.env.example backend/.env` en `cp .env.example .env`;
- `docker compose build`, `up -d --wait` en `migrate --seed`.

Daarna alle stappen uit `SPRINT_3_LOCAL_TESTING.md` §6–§8. Resultaten:

- **Catalogus:** 6 publieke ticket types; presale verborgen; *Last
  tickets* op `limited`.
- **Checkout met valse prijs en vals totaal:** `201`, subtotaal 13800,
  kosten 476, btw 864, totaal 14276. De valse waarden werden genegeerd.
- **Idempotency:**
  - replay → `200` en `Idempotent-Replayed: true`, dezelfde order;
  - andere payload → `idempotency_key_conflict`.
- **Ordertoken:** zonder of met een fout token → `404`.
- **Redirect is geen betaalbewijs:**
  - met de queue gestopt en de PSP-betaling op `paid` bleef de order op
    `pending_payment 0`;
  - na het starten van de queue: `paid 2`.
- **Webhooks:**
  - een geldig ondertekend duplicaat → `200 duplicate:true`, geen extra
    tickets;
  - een gewijzigde body of geen handtekening → `401`, opgeslagen als
    `rejected` zonder `provider_event_id`.
- **Pdf:**
  - met een ondertekende URL: `200 application/pdf`;
  - zonder handtekening: `403`;
  - de sandboxpagina via curl zonder CSRF → `419`.
- **Mail:** *Je tickets voor Demo Summer Festival (bestelling TO-…)* met 1
  bijlage in Mailpit.
- **Refunds:**
  - per ticket → `order processing 7138`; replay → `Idempotent-Replayed:
    true`;
  - daarna `partially_refunded`, met tickets `refunded` + `active`;
  - te veel → `refund_exceeds_balance`;
  - de rest → `refunded`, `refunded_minor 14276`.
- **Rechten:**
  - owner B op een order van A → `404`;
  - seller A die terugbetaalt → `403`.
- **Uitkomsten failed / canceled / pending:** telkens `pending_payment`
  en 0 tickets.
- **Browser (Playwright):**
  - marketplace → webshop met `--shop-primary: #7c3aed` → checkout →
    sandbox → return;
  - eerst `pending_payment`, daarna `paid` met 2 tickets;
  - localStorage zonder `ticketos`-sleutels; sessionStorage met 1
    ordertoken;
  - portaal: tabblad Bestellingen → refund van € 10,00 →
    `partially_refunded`.
- **Logs** van app, queue, nginx en scheduler: geen e-mailadressen,
  QR-tokens, ordertokens of webhookgeheimen.

Op de hoofdstack daarnaast gecontroleerd:

- een gratis order → `paid`, 1 ticket, geen betaling;
- mislukt → opnieuw betalen (poging 2) → `paid`, 1 ticket;
- een onbetaalde order annuleren → `cancelled`.

**Sandboxspecifiek, niet van toepassing op een Mac:**

- `composer install` in de container faalt hier op de TLS-proxy van de
  cloud-sandbox. Daarom is `vendor/` met host-composer geïnstalleerd.
- Op Linux moeten de bestanden van de clone van `HOST_UID` zijn. Dat
  staat in het testplan.

### 5.4 Niet uitgevoerd (NOT RUN / BLOCKED)

| Wat | Status | Reden |
|---|---|---|
| Echte PSP-integratie (bv. Mollie), echte betaling, refund of payout | **NOT RUN** (bewust) | contractmodel, configuratie en sandboxtoegang ontbreken; geen toestemming voor echte geldstromen |
| CI op GitHub voor deze sprint | zie §9 | wordt na de push gecontroleerd |
| Test op een fysieke Mac met Apple Silicon | **NOT RUN** | geen Mac in deze omgeving; de images zijn multi-arch en ongewijzigd t.o.v. Sprint 2 |
| Echte DNS-verificatie en TLS-uitgifte voor een eigen domein | **NOT RUN** | geen publiek domein; de logica is getest met een fake DNS-resolver |
| Pentest of externe security-review | **NOT RUN** | buiten scope; zie `TENANT_SECURITY_REPORT.md` §9 |
| Load test (meer dan 100 gelijktijdige gebruikers via HTTP) | **NOT RUN** | alleen de parallelle processentests hierboven |
| Pdf-weergave in verschillende pdf-lezers | **gedeeltelijk** | Content-Type, `%PDF-1.4`-header en de weergave via poppler (`pdftoppm`/`pdftotext`) gecontroleerd; niet in Acrobat, Preview of mobiele lezers |

## 6. Docker-instructies

Volledig stappenplan: [`SPRINT_3_LOCAL_TESTING.md`](SPRINT_3_LOCAL_TESTING.md).

Kort:

```bash
cp backend/.env.example backend/.env
```

```bash
docker compose build && docker compose up -d --wait
```

```bash
docker compose exec app php artisan migrate --seed
```

Daarna:

- storefront: http://localhost:5173;
- portaal: http://localhost:5174;
- Mailpit: http://localhost:8025.

**Bestaande `backend/.env`:** neem het Sprint 3-blok over uit
`.env.example`, vooral `TICKETOS_PAYMENT_WEBHOOK_BASE_URL=http://nginx`.

> `docker compose down -v` wist alle volumes, dus ook de lokale database.

## 7. Accounts (synthetisch, alleen lokaal)

Wachtwoord: `TicketOS-demo-2026`.

| Account | Gebruik in Sprint 3 |
|---|---|
| `owner.a@example.test` | bestellingen, terugbetalen en annuleren bij A |
| `seller.a@example.test` | ziet bestellingen; terugbetalen en annuleren geweigerd |
| `owner.b@example.test` | tenantisolatie (organisatie B, route B) |
| kopers | geen account; synthetische adressen `…@example.test` |

## 8. Fouten gevonden en opgelost tijdens de sprint

| Fout | Oplossing |
|---|---|
| De parallelle refund-worker deed echte HTTP-calls naar `localhost:8080` | `Http::fake()` in `payment-worker.php` |
| De OpenAPI-dump bevatte YAML-anchors (`id001`) | dump zonder aliassen |
| Documentatie wijkte af van de code | gecorrigeerd: geen `checkout_url` op topniveau; het token komt ook bij een replay terug; `limited` i.p.v. `low`; de TXT-naam; `payment_method_unavailable` = 201; methodenamen `retrieve*`; webhookstatus `received`; support zonder order- of financiële rechten |
| Storefront: dubbele sleutel `order` in `OrderPage` | ref hernoemd naar `current` |
| Organisatorportaal: de melding verdween door `open()` | parameter `keepNotice` toegevoegd |
| Checkout: misleidende melding bij een niet-UUID-key | eigen melding en regressietest (§2.9) |
| Testaannames | tabelnaam `organization_branding`; een ongeldige handtekening geeft 401, niet 200 |

## 9. Git, push en PR

De commits op `claude/zealous-cerf-2dbawz` sinds `origin/main`:

| Commit | Inhoud |
|---|---|
| `18fdf95` | ADR-0012 aanvaard |
| `262b027` | domein, sandbox-PSP en HTTP-laag |
| `7b2b62d` | tests |
| `4cf9bf1` | seeder en `.env.example` |
| `316365a` | frontend |
| `a5851ae` | ADR-0013 en documentatie |
| `5ba7a81` | checkout: correcte melding bij een niet-UUID-key |
| `69827dc` | testplan en rapport |
| `ca6e583` | `guzzlehttp/guzzle` 8.7.0 → 8.8.1 (en `psr7` 3.6.1 → 3.7.0) |
| + deze commit | PR-link en CI-resultaat in dit rapport |

**Push:** bevestigd. `origin/claude/zealous-cerf-2dbawz` stond op
`ca6e583`.

**PR:** wietsedeprins/ticketOS#17
(https://github.com/wietsedeprins/ticketOS/pull/17), naar `main`.

**CI op `ca6e583`:** alle 4 jobs `success`:

- Lint & test (PHP 8.4, MariaDB 13.1, Redis 8.12);
- Lint, typecheck, test & build (Node 22);
- Format, analyze & test (Flutter 3.50);
- Compose stack from a fresh clone + smoke tests.

Het eerste CI-resultaat op `69827dc` faalde op de stap `composer audit`.
Er was die dag een nieuwe advisory voor Guzzle gepubliceerd
(GHSA-jxpx-53gf-mvvw: de Proxy-header van een request werd als
HTTP-proxy gebruikt op CLI-applicatieservers). Dat is opgelost met
`ca6e583`.

Na de patch zijn lokaal uitgevoerd:

- `composer audit` → geen advisories;
- `composer validate --strict` → geldig;
- de volledige backend-suite → 370 passed (exit 0).

## 10. Open punten en risico's

**Beslissingen voor de producteigenaar** (ADR-0013):

1. De betaalroutes A/B, en de blokkering van live-modus tot het
   contractmodel goedgekeurd is.
2. Automatische *unallocated refunds* bij een te late of dubbele betaling.
3. Refunds vragen `finance.manage`; een betaalde order annuleren vraagt
   ook `orders.manage`.
4. Klanten per organisator, geen globaal klantprofiel.

**Juridisch en PSP** (`PSP_LEGAL_DEPENDENCIES.md`). Deze punten blokkeren
een echte PSP:

- het contractmodel en de geldstromen (wie is merchant of record, wie
  houdt gelden vast);
- de keuze van de PSP (Mollie is kandidaat, niet definitief);
- de sandboxtoegang;
- facturatie en btw-behandeling van servicekosten;
- het herroepingsrecht en de voorwaarden.

**Bekende beperkingen:**

- De eventpagina toont de webshopbranding nog niet. Het endpoint geeft
  geen branding terug; de webshoppagina wel.
- De omschrijvingen van orderregels, het mailonderwerp en de pdf gebruiken
  de basisnamen van het event en het ticket type, niet de vertaalde (bv.
  *Demo Summer Festival* / *Weekend pass* i.p.v. *Demo Zomerfestival* /
  *Weekendpas*).
- Er is nog geen portaal-UI voor branding, domeinen,
  `commerce-settings` en betaalaccounts. De API bestaat en is getest.
- Ongebruikte placeholder-i18n-sleutels uit Sprint 0 staan nog in de
  storefront.
- Er is nog geen ledger, commissie, factuur, payout of reconciliatie
  (Sprint 5). Er worden in deze sprint geen boekingen gemaakt.
- Er is nog geen tickettransfer of personalisatie (Sprint 4).
- Een bestaande `backend/.env` zonder het Sprint 3-blok werkt, maar
  bevestigt betalingen pas na ±1 minuut, via het vangnet.

**Risico's:**

- De eigen pdf-generator is bewust minimaal. Bij complexere layouts
  (logo's, meerdere talen met speciale tekens) is een bibliotheek
  mogelijk nodig. Dat vraagt een ADR.
- On-demand TLS voor eigen domeinen vraagt een reverse proxy met
  allowlist-callback, zoals Caddy of Traefik. Die moet bij de
  productie-infra gekozen worden (`DNS_TLS.md`).
