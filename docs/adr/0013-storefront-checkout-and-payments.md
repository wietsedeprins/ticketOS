# ADR-0013: Storefront, checkout, betalingen en ticketuitgifte (Sprint 3)

- **Status:** Proposed — wacht op goedkeuring van de producteigenaar
- **Datum:** 2026-12-16
- **Beslissers:** producteigenaar (goedkeuring), ontwikkelteam (voorstel)
- **Gerelateerd:** PRD §4.6–§4.9, Architecture §6–§9, Database §6–§8 en
  §10, API §3–§6, ADR-0003, ADR-0011, ADR-0012,
  `docs/PAYMENT_LIFECYCLE.md`, `docs/PSP_LEGAL_DEPENDENCIES.md`,
  `docs/DNS_TLS.md`

## Context

Sprint 3 levert de marketplace, organisatorwebshops, checkout,
betalingen, webhooks, ticketuitgifte, annulering en refunds. CLAUDE.md
§6–§8 vraagt: geen ticket zonder server-side bevestigde betaling, geen
dubbele uitgifte of refund, idempotency overal en PSP-calls buiten
DB-transacties.

Twee dingen ontbreken nog: een gekozen PSP en een goedgekeurd
contractmodel. Sprint 3 mag daarom **geen echte geldstromen**
activeren. Mollie blijft kandidaat. Deze ADR legt vast hoe we bouwen
zonder op die beslissingen vooruit te lopen.

## Beslissing

### 1. Modules en routes

Nieuwe modules:
- `Orders`: checkout, prijs-snapshots, orderstatus;
- `Payments`: PSP-abstractie, sandbox-PSP, webhooks, refunds,
  annulering;
- `Tickets`: uitgifte, QR-tokens, pdf, mail;
- `Customers`;
- `Storefront`: catalogus, branding, domeinen.

Publieke routes staan onder `/api/v1/storefront/…`. Ze hebben geen
login en geen tenantcontext. De organisatie wordt afgeleid uit:
- de slug in de URL;
- of een geverifieerd eigen domein (`/storefront/domains/resolve`).

Interne ID's van de client worden nooit vertrouwd: een event of ticket
type van een andere organisatie geeft 404.

Organisatorbeheer staat onder `/organizations/{organization}/…`:
- `orders`
- `refunds`
- `branding`
- `domains`
- `commerce-settings`
- `payment-accounts`

PSP-webhooks komen binnen op `POST /api/v1/webhooks/payments/{provider}`.

### 2. Checkoutflow

`POST /storefront/checkout` voert drie stappen uit in één verzoek:

1. Het maakt een reservatie via de bestaande engine (ADR-0012). Dat is
   dezelfde voorraad als bij elk ander kanaal.
2. Het maakt de order met snapshots (zie §3).
3. Na de commit maakt het een betaling bij de PSP. Een expliciet
   gratis order wordt in plaats daarvan meteen bevestigd en uitgegeven.

Idempotency:
- Een `Idempotency-Key` (UUID per poging) is verplicht.
- Dezelfde key met dezelfde payload geeft dezelfde order en betaling
  terug.
- Een andere payload met dezelfde key geeft
  `409 idempotency_key_conflict`. Die code is gelijk aan Sprint 2.

Als de PSP onbereikbaar is:
- Blijft de order `pending_payment` met `payment_error` gevuld.
- Kan de koper opnieuw betalen (`POST /storefront/orders/{order}/payments`).
- Het aantal pogingen is begrensd door `payments.max_attempts_per_order`.

Koper-toegang tot een order zonder account:
- Via een order-access-token: een HMAC van het order-ID met de app-key.
- De koper stuurt het als `X-Order-Token`.
- De browser bewaart het alleen in `sessionStorage`.
- Op een ander toestel volgt de koper de link uit de bevestigingsmail.

### 3. Prijzen, snapshots, btw en kosten

De server berekent alle bedragen. Prijs-, korting- of totaalvelden in
het verzoek worden genegeerd; de test op prijsmanipulatie bewijst dat.

Per orderregel bewaren we als snapshot:
- omschrijving en categorie;
- eenheidsprijs en korting;
- servicekost per stuk en totaal;
- btw-tarief van het ticket en van de servicekost (basispunten);
- btw-bedrag en regeltotaal;
- valuta.

Prijzen zijn bruto (ADR-0012 §3). De berekening:
- `servicekost = aantal × vaste_fee + half_up(tickettotaal × fee_bp)`
- `btw = inbegrepen(tickettotaal, ticket_bp) + inbegrepen(servicekost, fee_bp_btw)`
- Afronding is half-up, in integer minor units.
- Een gratis regel krijgt nooit servicekosten.

Er zijn geen hardgecodeerde tarieven:
- Platformdefaults komen uit `config/ticketos.php`
  (`TICKETOS_DEFAULT_*`, standaard 0).
- Elke organisatie kan eigen waarden zetten met
  `PUT /commerce-settings` (`finance.manage`), binnen
  configureerbare maxima.
- Wijzigingen gelden alleen voor nieuwe orders. Bestaande orders
  behouden hun snapshot.
- De demo-seeder gebruikt illustratieve waarden (6 %/21 %, € 1 + 2 %).
  Dat is geen fiscaal advies.

Gratis orders: een order met totaal 0 wordt alleen meteen bevestigd als
`commerce.free_orders_enabled` aan staat. Anders geeft de API
`409 free_orders_disabled`.

### 4. PSP-abstractie, betaalroutes en accounts

**Interface.** Businesslogica praat alleen met de interface
`PaymentProvider`:
- `createPayment`, `retrievePayment`, `cancelPayment`;
- `createRefund`, `retrieveRefund`;
- `webhookAccountRef`, `verifyWebhook`.

**Sandbox-provider.** De enige implementatie in deze sprint is de
ingebouwde `SandboxPsp`. Het is een echte, apart opgeslagen provider
die zich gedraagt als een PSP:
- een hosted checkoutpagina;
- ondertekende webhooks via de queue, die echt over HTTP worden
  bezorgd, met retries;
- asynchrone refunds;
- expiry.
Geen geld beweegt.

**Betaalroutes** (PRD §4.7), per organisatie in te stellen via
`payment_route`:
- `platform` (route A): betaling op het TicketOS-platformaccount
  (`payment_accounts.organization_id IS NULL`).
- `organizer` (route B): betaling op het eigen PSP-account van de
  organisator.

**Live is geblokkeerd.** Zolang `payments.allow_live=false`:
- weigert de resolver elk live account;
- de API kan geen live accounts aanmaken;
- in productie staat de sandbox uit.

**Webhooksecrets** worden versleuteld opgeslagen (encrypted cast) en
nooit teruggegeven.

### 5. Orderstatus, betaalstatus en webhooks

Orderstatussen:

```
pending_payment → paid → partially_refunded → refunded
pending_payment → expired | cancelled
paid            → cancelled   (organisator: volledige refund)
```

**De PSP is leidend.** Wat de trigger ook is (webhook, polling van de
koper, sync-job, antwoord bij creatie), de status die we toepassen is
altijd opgehaald bij de provider. Een webhook-body of een
browserredirect wordt nooit vertrouwd.

**Webhookverwerking:**
1. De signature wordt geverifieerd met het secret van het genoemde
   account.
   - Bij een fout bewaren we het event als `rejected`, zonder
     `provider_event_id`. Zo kan een vervalst event het echte niet
     blokkeren.
   - Het antwoord is `401`.
2. Een geldig event bewaren we één keer per `(provider, provider_event_id)`
   (unieke index). Een duplicaat geeft `200 {duplicate:true}` zonder
   tweede verwerking.
3. Een queue-job haalt de status bij de provider op en past die toe.
   - De job heeft retries met backoff.
   - `ticketos:payments-sync` (elke minuut) is het vangnet voor gemiste
     webhooks.

**Statusspiegel.** De betaalstatus gaat alleen vooruit:
- `created 0 < open 1 < pending 2 < mislukt/geannuleerd/verlopen 3 < paid 4`;
- `paid` wint altijd.
Gevolg: een vertraagd "open" na "paid" verandert niets, en
out-of-order events komen op hetzelfde resultaat uit.

**Te late of dubbele betaling.**
- Betaling na expiry: de reservatie wordt waar mogelijk opnieuw
  geclaimd (`reclaim`).
- Lukt dat niet (uitverkocht, event gesloten, order geannuleerd, of een
  tweede betaling): dan volgt automatisch een **unallocated refund**
  (`refunds.kind = unallocated`).
- Geld van een koper verdwijnt dus nooit zonder ticket of terugbetaling.

**Expiry.** `ticketos:orders-expire` synchroniseert eerst de open
betalingen bij de PSP. Pas daarna wordt een onbetaalde order `expired`
en komt de voorraad vrij.

### 6. Refunds en annulering

Statussen: `requested → processing → refunded | failed`. Een `failed`
refund kan opnieuw (`finance.manage`) en hergebruikt hetzelfde record.

Bij het aanvragen gebeurt in één transactie:
- **Bedrag reserveren** met een conditionele UPDATE:
  `payments.refunded_minor + x <= amount_minor`. Dat voorkomt
  over-refund, ook bij parallelle verzoeken (bewezen met 30
  gelijktijdige processen).
- **Tickets afhandelen** bij een volledige of per-ticket refund: ze
  worden `refunded`, hun QR-tokens worden ingetrokken en de voorraad
  komt terug.
- **Gedeeltelijk bedrag** (`amount_minor`): de tickets blijven geldig.

Daarna:
- De PSP-call gebeurt na de commit.
- Pas de bevestiging van de provider zet `orders.refunded_minor` en de
  status `partially_refunded`/`refunded`.

Annulering:
- Een order in `pending_payment` sluit; open PSP-betalingen worden
  geannuleerd en de voorraad komt vrij.
- Een betaalde order wordt volledig terugbetaald en de tickets worden
  ingetrokken. Daarvoor zijn `orders.manage` én `finance.manage` nodig.
- Een herhaalde annulering doet niets.

Rechten:
- refund en refund-retry: `finance.manage`;
- annuleren en mail opnieuw versturen: `orders.manage`;
- lezen: `orders.view` (ook event-scoped) of API-scope `orders:read`.
- API-keys kunnen niet terugbetalen of annuleren.

### 7. Tickets, QR-tokens en lockvolgorde

**Uitgifte:**
- Alleen voor een order die `paid` is of expliciet gratis.
- In dezelfde transactie die de betaling als `paid` vastlegt, onder de
  order-rowlock.
- De unieke index `(order_item_id, sequence)` maakt dubbele uitgifte
  onmogelijk. Bewezen met 30 parallelle webhooks en een race tussen
  webhook en sync.

**Ticketnummer:** 12 tekens, uniek per event. Het is een referentie,
geen toegangsbewijs.

**QR-token:**
- Formaat: `T1.` + base64url(HMAC-SHA256(token_key, `ticket:<id>:v<versie>`)).
- Bevat geen persoonsgegevens.
- We bewaren alleen de SHA-256-hash (`ticket_tokens`).
- Het token kan opnieuw afgeleid worden voor een geautoriseerde
  download.
- Bij revoke of refund gaat de versie omhoog en wordt de oude hash
  ingetrokken.
- De sleutel komt uit `TICKETOS_TICKET_TOKEN_KEY` (secret manager).
  Lokaal wordt ze afgeleid uit `APP_KEY`, met een waarschuwing.

**Pdf en mail:**
- Een minimale pdf-renderer zonder externe dependency.
- Download via een tijdelijke signed URL (30 min).
- Mail via de queue, met de pdf als bijlage.

**Lockvolgorde.** Elke transactie in de orderflow neemt locks in deze
volgorde, om deadlocks te vermijden:

```
order → payment(s) → refund → reservation → event → inventory → promotion
```

### 8. Storefront, branding en eigen domeinen

**Branding:**
- Alleen weergavenaam, tagline, twee kleuren (`#rrggbb`, gevalideerd)
  en een support-e-mail.
- De storefront rendert kleuren alleen als CSS custom properties.
- Geen organisator-HTML/CSS (XSS).

**Eigen domein:**
- De organisator verifieert via een TXT-record
  (`_ticketos.<domein>` met waarde `ticketos-verify=<token>`).
- Pas daarna routeren we het domein en geven we certificaten uit
  (on-demand TLS met de `tls-allowed`-check).
- Platformhosts zijn gereserveerd.
- Details staan in `docs/DNS_TLS.md`.

**Consent:**
- De opt-in voor marketing door de organisator staat nooit standaard
  aan.
- Hij geldt alleen voor die organisator, nooit voor TicketOS.
- We leggen vast: purpose, bron, policyversie en tijdstip.

**Klanten** zijn per organisator. Hetzelfde e-mailadres bij twee
organisatoren geeft twee klanten (GDPR: de organisator is
verantwoordelijke).

### 9. Uitgesteld

- **Ledger, commissies, facturen, payouts en reconciliatie:** Sprint 5.
  Er worden nog geen ledger-boekingen gemaakt.
- **Ticket transfer, wallets en personalisatie:** Sprint 4.
- **Een concrete PSP-adapter (bv. Mollie):** pas na keuze van
  contractmodel, configuratie en sandboxtoegang. Zie
  `docs/PSP_LEGAL_DEPENDENCIES.md`.
- **Kanaalquota:** zoals ADR-0012.

## Gevolgen

- Een echte PSP toevoegen is een nieuwe `PaymentProvider`-implementatie
  plus configuratie. De businesslogica, webhookverwerking en tests
  blijven hetzelfde.
- De sandbox moet in productie uit blijven
  (`TICKETOS_PAYMENTS_SANDBOX_ENABLED=false`, zo is de default bij
  `APP_ENV=production`).
- Een organisatie op route B zonder actief account kan niet verkopen
  (`route_ready=false`). De checkout maakt dan wel de order en de
  reservatie aan (`201`), maar met
  `payment_error = payment_method_unavailable`. De reservatie verloopt
  vanzelf. Een nieuwe betaalpoging geeft `409 payment_method_unavailable`.

## Te beslissen door de producteigenaar

1. Akkoord met de betaalroutes A/B en de blokkering van live-modus tot
   het contractmodel goedgekeurd is.
2. Akkoord met automatische unallocated refunds bij een te late of
   dubbele betaling.
3. Akkoord dat refunds `finance.manage` vragen en dat een betaalde
   order annuleren beide rechten vraagt.
4. Akkoord met per-organisator klanten (geen globaal klantprofiel).
