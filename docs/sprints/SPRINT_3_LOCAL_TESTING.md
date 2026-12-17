# Sprint 3 — Lokale testhandleiding

Doel: op je eigen machine (Mac Apple Silicon, Intel-Mac of Linux)
uitsluitend via Docker aantonen dat Sprint 3 werkt:

- marketplace en organisatorwebshop met branding;
- checkout met serverprijzen, btw en servicekosten;
- betalen via de **sandbox-PSP** (geen echt geld);
- tickets pas na PSP-bevestiging (webhook), niet na de browserredirect;
- duplicate en ongeldige webhooks;
- volledige en gedeeltelijke terugbetaling;
- pdf en bevestigingsmail.

Je hebt geen lokale PHP, Node, MariaDB of Redis nodig.

> Er bestaat in deze sprint **geen koppeling met een echte PSP**. Elke
> betaling en terugbetaling loopt via de ingebouwde sandbox-PSP. Er gaat
> nergens echt geld over.

Meer informatie:

- algemene uitleg en poorten: [`docs/LOCAL_DEVELOPMENT.md`](../LOCAL_DEVELOPMENT.md);
- de Sprint 2-checks (catalogus, voorraad, reservaties):
  [`SPRINT_2_LOCAL_TESTING.md`](SPRINT_2_LOCAL_TESTING.md);
- de betaallevenscyclus: [`docs/PAYMENT_LIFECYCLE.md`](../PAYMENT_LIFECYCLE.md).

## 0. Vereisten

- Docker Desktop (of Docker Engine) met Compose v2.20+
  (`docker compose version`).
- Git, `curl` en `python3`. Op macOS installeer je python3 eventueel via
  `xcode-select --install`.
- Ongeveer 5 GB vrije schijf.
- Vrije poorten 8080, 5173–5175, 8025, 8333, 33060 en 63790.
- Geef Docker Desktop minstens 4 CPU's en 6 GB geheugen.

## 1. Clone en branch

```bash
git clone https://github.com/wietsedeprins/ticketOS.git ticketos-sprint3
```

```bash
cd ticketos-sprint3
```

```bash
git checkout claude/zealous-cerf-2dbawz
```

Na de merge gebruik je gewoon `main`.

Heb je al een clone van een vorige sprint? Gebruik dan:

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

> **Hergebruik je een `backend/.env` van Sprint 0, 1 of 2?** Kopieer dan
> het volledige blok `# --- Storefront, checkout & payments (Sprint 3 …`
> uit `backend/.env.example` naar je eigen `backend/.env`.
>
> Het belangrijkste is `TICKETOS_PAYMENT_WEBHOOK_BASE_URL=http://nginx`.
> Zonder die regel stuurt de sandbox-PSP zijn webhooks naar
> `localhost:8080` *binnen* de container en komen ze nooit aan. Betalingen
> worden dan alleen bevestigd via het vangnet (`ticketos:payments-sync`,
> elke minuut via de scheduler), dus pas na ±1 minuut in plaats van na
> enkele seconden.

> Gebruik in de browser **`localhost`**, niet `127.0.0.1`
> (sessiecookie en CSRF).

## 3. Bouwen en starten

```bash
docker compose build
```

```bash
docker compose up -d --wait
```

```bash
docker compose ps
```

Verwacht:

- `app`, `queue`, `scheduler`, `nginx`, `mariadb`, `redis`, `mailpit`,
  `s3` en `frontend` staan op `Up … (healthy)`;
- `s3-init` staat op `Exited (0)`.

Wat deze sprint nodig heeft:

- **queue**: verstuurt sandbox-webhooks, verwerkt ze, en verstuurt
  bevestigingsmails;
- **scheduler**: elke minuut de vangnetten. Dat zijn het ophalen van de
  PSP-status, het laten vervallen van onbetaalde orders en het laten
  verlopen van sandbox-betalingen.

## 4. Migraties en demo-data

```bash
docker compose exec app php artisan migrate --seed
```

Verwacht:

- 4 nieuwe migraties `2026_12_17_000100 … 000400` op `DONE`;
- als laatste regel van de seeder:
  `Seeded demo commerce: platform sandbox account, A on the platform route (branding, demo fees), B on its own sandbox account.`

De seeders zijn idempotent: een tweede run slaat bestaande data over.

Helemaal opnieuw beginnen. **Dit wist alle data in de lokale database
`ticketos`:**

```bash
docker compose exec app php artisan migrate:fresh --seed
```

**Demo-commerce (synthetisch):**

| Organisatie | Betaalroute | Instellingen |
|---|---|---|
| Demo Festival A (`demo-festival-a`) | **A: TicketOS-platformaccount** (sandbox) | branding paars/oranje, btw tickets 6 %, servicekosten € 1,00 + 2 % per ticket, btw op servicekosten 21 % |
| Demo Club B (`demo-club-b`) | **B: eigen account van de organisator** (sandbox) | geen kosten, geen btw |

De btw- en kostpercentages zijn illustratieve demowaarden en geen
fiscaal advies. Ze staan in de database en niet in de code.

## 5. Testaccounts (synthetisch, alleen lokaal)

Wachtwoord voor alle accounts: `TicketOS-demo-2026`

| Account | Wat je ermee test |
|---|---|
| `owner.a@example.test` | bestellingen bekijken, terugbetalen en annuleren bij A |
| `seller.a@example.test` | mag bestellingen **niet** terugbetalen (geen `finance.manage`) |
| `owner.b@example.test` | organisatie B, voor de tenantisolatie |

Kopers hebben geen account nodig.

## 6. Testen in de browser

### 6.1 Marketplace en webshop: http://localhost:5173

1. **Marketplace.** Open http://localhost:5173. Verwacht:
   - de titel *Ontdek evenementen*;
   - de 2 gepubliceerde events, van A en van B;
   - het draft-event *Demo Winter Club Night* staat er **niet** bij.
2. **Webshop met branding.** Open
   http://localhost:5173/o/demo-festival-a. Verwacht:
   - de naam *Demo Festival A* en de tagline;
   - paarse knoppen en accenten (`#7c3aed`);
   - het supportadres `support.a@example.test`.
3. **Eventpagina.** Klik *Tickets* bij *Demo Zomerfestival*. Verwacht:
   - per ticket type de prijs (bv. *Weekendpas € 69,00*);
   - *Last tickets* staat op *Bijna uitverkocht*;
   - het verborgen presale-ticket staat er niet bij.
4. **Bestellen.** Kies 2 × *Weekendpas*. Vul in:
   - een synthetisch e-mailadres, bv. `koper.browser@example.test`;
   - een voor- en achternaam.

   Vink *Ik aanvaard de ticketvoorwaarden* aan en klik *Verder naar
   betalen*. Verwacht: je komt op de sandboxbetaalpagina
   (`localhost:8080/sandbox-psp/checkout/sbx_tr_…`) met de melding
   *Testomgeving: er vindt geen echte betaling plaats.* Het bedrag is
   **€ 142,76**:
   - tickets 2 × € 69,00 = € 138,00;
   - servicekosten € 4,76 (2 × € 1,00 + 2 % van € 138,00);
   - waarvan btw € 8,64 (inbegrepen).
5. **Betalen.** Klik *Geslaagde betaling simuleren*. Verwacht:
   - je komt terug op `localhost:5173/orders/<id>/return`;
   - eerst staat er even *Wachten op bevestiging van de betaling*. Dat is
     **correct**: de redirect is geen betalingsbewijs;
   - binnen enkele seconden, zodra de webhook verwerkt is, verschijnt
     *Betaald — je tickets zijn klaar*;
   - er staan 2 tickets en een knop *Tickets downloaden (pdf)*.
6. **Pdf.** Klik *Tickets downloaden (pdf)*. Verwacht: een pdf met 2
   tickets, elk met ticketnummer en QR-code. De QR-code bevat geen naam
   of e-mailadres.
7. **E-mail.** Open Mailpit: http://localhost:8025. Verwacht:
   - een mail *Je tickets voor Demo Summer Festival (bestelling TO-…)*
     aan je testadres;
   - met de pdf als bijlage.
8. **Andere uitkomsten.** Herhaal stap 3–4 en kies op de sandboxpagina
   telkens een andere knop:

   | Knop | Verwacht op de returnpagina |
   |---|---|
   | *Mislukte betaling simuleren* | *De betaling is niet gelukt…*, de knop *Opnieuw proberen te betalen*, 0 tickets |
   | *Betaling annuleren* | idem, 0 tickets |
   | *Betaling in behandeling simuleren* | blijft op *Wachten op bevestiging…*, 0 tickets |

   Klik na *Mislukte betaling* op *Opnieuw proberen te betalen*. Je krijgt
   een nieuwe sandboxbetaling (poging 2) voor dezelfde bestelling. Na
   *Geslaagde betaling* krijg je de tickets één keer.
9. **Gratis ticket.** Bestel 1 × *Kids (free registration)*. De knop heet
   *Gratis tickets aanvragen*. Verwacht: geen sandboxpagina; de bestelling
   staat meteen op betaald met 1 ticket (expliciet toegestane gratis
   order).
10. **Geen tokens in localStorage.** Open de DevTools van je browser
    (Application → Storage). Verwacht:
    - localStorage bevat geen `ticketos`-sleutels;
    - sessionStorage bevat `ticketos.order.<id>`, het toegangstoken van
      de bestelling. Het verdwijnt wanneer je het tabblad sluit.
11. **Taal.** Wissel NL, FR en EN. Alle teksten en statussen worden
    vertaald.

### 6.2 Organisatorportaal: http://localhost:5174

1. Meld aan als `owner.a@example.test` en klik bij *Demo Festival A* op
   **Openen**.
2. Open het tabblad **Bestellingen**. Verwacht: je bestellingen uit §6.1
   met nummer, klant, event, status en totaal. Bestellingen van B zie je
   niet.
3. Filter op status *Betaald* en klik op het **bestelnummer**. Verwacht:
   - bestelregels met de prijs-, btw- en kostensnapshot;
   - betalingen, tickets en de statushistoriek.
4. **Gedeeltelijke terugbetaling.** Vul bij *Bedrag gedeeltelijke
   terugbetaling* `10,00` in, klik *Bedrag terugbetalen* en bevestig.
   Verwacht:
   - de melding *Terugbetaling aangevraagd; de status wordt bijgewerkt
     zodra de betaalprovider bevestigt.*;
   - na enkele seconden (herlaad of open de bestelling opnieuw) staat de
     status op *Gedeeltelijk terugbetaald*, met een terugbetaling van
     € 10,00 op *refunded*;
   - de tickets blijven geldig.
5. **Volledige terugbetaling.** Klik *Resterend bedrag terugbetalen* en
   bevestig. Verwacht:
   - de status *Terugbetaald*;
   - alle tickets op *refunded* (ongeldig);
   - de storefront-orderpagina toont *Terugbetaald*.
6. **Annuleren.** Open een onbetaalde bestelling (*Wacht op betaling*) en
   klik *Bestelling annuleren*. Verwacht: de status *Geannuleerd*; de
   voorraad komt vrij.
7. **Rechten.** Meld aan als `seller.a@example.test`. Verwacht:
   - de verkoper ziet de bestellingen (`orders.view`);
   - de knoppen om terug te betalen en te annuleren ontbreken (geen
     `finance.manage` of `orders.manage`).

   Ook als je de UI omzeilt, weigert de server (403, zie §7.9).

## 7. Testen met curl (API)

Shellvariabelen gelden per terminalsessie. Voer de blokken in volgorde
uit.

### 7.1 Catalogus ophalen

```bash
B=http://localhost:8080/api/v1
```

```bash
EV=$(curl -s -H 'Accept: application/json' $B/storefront/organizations/demo-festival-a/events/demo-summer-festival); EVENT=$(echo "$EV" | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['event']['id'])"); WEEKEND=$(echo "$EV" | python3 -c "import json,sys;print([t['id'] for t in json.load(sys.stdin)['data']['ticket_types'] if t['name']=='Weekendpas'][0])"); echo $EVENT $WEEKEND
```

```bash
echo "$EV" | python3 -c "import json,sys;[print(t['name'], t['price_minor'], t['availability']) for t in json.load(sys.stdin)['data']['ticket_types']]"
```

Verwacht: 6 ticket types, bv. `Weekendpas 6900 available` en
`Last tickets 2500 limited`. Het presale-type staat er niet bij.

### 7.2 Checkout met gemanipuleerde prijs

De body stuurt bewust een valse prijs en een vals totaal mee
(`unit_price_minor: 1`, `total_minor: 1`):

```bash
BODY="{\"organization\":\"demo-festival-a\",\"event_id\":\"$EVENT\",\"channel\":\"organizer_store\",\"items\":[{\"ticket_type_id\":\"$WEEKEND\",\"quantity\":2,\"unit_price_minor\":1}],\"total_minor\":1,\"buyer\":{\"email\":\"koper.curl@example.test\",\"first_name\":\"Test\",\"last_name\":\"Koper\"},\"locale\":\"nl\",\"terms_accepted\":true}"
```

De Idempotency-Key van een checkout moet een UUID zijn:

```bash
CKEY=$(python3 -c "import uuid;print(uuid.uuid4())"); echo $CKEY
```

```bash
curl -s -D /tmp/h.txt -o /tmp/co.json -H 'Accept: application/json' -H 'Content-Type: application/json' -H "Idempotency-Key: $CKEY" -d "$BODY" $B/storefront/checkout; grep -iE "^HTTP|idempotent" /tmp/h.txt
```

```bash
python3 -c "import json;d=json.load(open('/tmp/co.json'))['data'];o=d['order']['attributes'];print(o['order_number'],o['status'],o['subtotal_minor'],o['service_fee_minor'],o['tax_minor'],o['total_minor'],o['payment']['status'])"
```

Verwacht:

- `HTTP/1.1 201 Created` en `Idempotent-Replayed: false`;
- `TO-… pending_payment 13800 476 864 14276 open`;
- de valse prijs en het valse totaal worden genegeerd.

```bash
ORDER=$(python3 -c "import json;print(json.load(open('/tmp/co.json'))['data']['order']['id'])"); OTOKEN=$(python3 -c "import json;print(json.load(open('/tmp/co.json'))['data']['access_token'])"); PAYURL=$(python3 -c "import json;print(json.load(open('/tmp/co.json'))['data']['order']['attributes']['payment']['checkout_url'])"); REF=${PAYURL##*/}; echo $ORDER $REF
```

### 7.3 Idempotency

Zelfde request nog eens (retry):

```bash
curl -s -D - -o /dev/null -H 'Accept: application/json' -H 'Content-Type: application/json' -H "Idempotency-Key: $CKEY" -d "$BODY" $B/storefront/checkout | grep -iE "^HTTP|idempotent"
```

Verwacht: `200 OK` en `Idempotent-Replayed: true`. Er komt geen tweede
bestelling of reservatie bij.

Dezelfde key met een andere payload:

```bash
curl -s -H 'Accept: application/json' -H 'Content-Type: application/json' -H "Idempotency-Key: $CKEY" -d "${BODY/\"quantity\":2/\"quantity\":3}" $B/storefront/checkout | python3 -c "import json,sys;print(json.load(sys.stdin)['error']['code'])"
```

Verwacht: `idempotency_key_conflict`.

Een key die geen UUID is:

```bash
curl -s -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-checkout-001' -d "$BODY" $B/storefront/checkout | python3 -c "import json,sys;e=json.load(sys.stdin)['error'];print(e['code'], '-', e['message'])"
```

Verwacht: `idempotency_key_invalid - De Idempotency-Key van een
bestelling moet een UUID zijn …`.

### 7.4 Ordertoegang

Een bestelling is alleen leesbaar met het toegangstoken uit de
checkout-response:

```bash
curl -s -o /dev/null -w "%{http_code}\n" -H 'Accept: application/json' $B/storefront/orders/$ORDER
```

```bash
curl -s -o /dev/null -w "%{http_code}\n" -H 'Accept: application/json' -H 'X-Order-Token: verkeerd' $B/storefront/orders/$ORDER
```

Verwacht: beide `404`. Zonder of met een fout token bestaat de bestelling
niet.

```bash
curl -s -H 'Accept: application/json' -H "X-Order-Token: $OTOKEN" $B/storefront/orders/$ORDER | python3 -c "import json,sys;o=json.load(sys.stdin)['data']['attributes'];print(o['status'], len(o['tickets']))"
```

Verwacht: `pending_payment 0`.

### 7.5 De redirect is geen betalingsbewijs

Stop tijdelijk de queue-worker, zodat de webhook niet verwerkt kan worden:

```bash
docker compose stop queue
```

Laat de sandbox-PSP de betaling op betaald zetten. Dat is wat de
sandboxpagina doet wanneer je *Geslaagde betaling simuleren* klikt:

```bash
docker compose exec app php artisan ticketos:sandbox-psp complete $REF paid
```

Verwacht: `Sandbox payment sbx_tr_… is now paid.`

```bash
curl -s -H 'Accept: application/json' -H "X-Order-Token: $OTOKEN" $B/storefront/orders/$ORDER | python3 -c "import json,sys;o=json.load(sys.stdin)['data']['attributes'];print(o['status'], len(o['tickets']))"
```

Verwacht: nog altijd `pending_payment 0`. TicketOS geeft geen tickets uit
zolang het de bevestiging niet zelf van de PSP heeft.

Start de queue opnieuw. De webhook wordt nu bezorgd en verwerkt:

```bash
docker compose start queue
```

Wacht ongeveer 10 seconden:

```bash
curl -s -H 'Accept: application/json' -H "X-Order-Token: $OTOKEN" $B/storefront/orders/$ORDER | python3 -c "import json,sys;o=json.load(sys.stdin)['data']['attributes'];print(o['status'], len(o['tickets']))"
```

Verwacht: `paid 2`.

Ook zonder webhook komt het goed: het vangnet
`ticketos:payments-sync` (elke minuut via de scheduler) haalt de status
zelf bij de PSP op.

### 7.6 Duplicate en ongeldige webhooks

Bouw een geldig ondertekende kopie van de laatst verwerkte webhook, met
hetzelfde event-id. Dit gebruikt het webhookgeheim van het lokale
sandboxaccount en werkt dus alleen lokaal:

```bash
OUT=$(docker compose exec -T app php artisan tinker --execute='$e=App\Domain\Payments\Models\PaymentWebhookEvent::where("processing_status","processed")->latest("id")->firstOrFail();$a=App\Domain\Payments\Models\PaymentAccount::findOrFail($e->payment_account_id);$w=app(App\Domain\Payments\Sandbox\SandboxWebhookSigner::class)->build($a->webhook_secret,$e->provider_event_id,"payment.updated",$a->provider_account_ref,$e->resource_ref,null);echo $w["body"],PHP_EOL,$w["headers"]["X-Sandbox-Signature"],PHP_EOL;'); WBODY=$(echo "$OUT" | sed -n 1p); WSIG=$(echo "$OUT" | sed -n 2p); echo "$WBODY"
```

**Duplicate** (geldige handtekening, hetzelfde event-id):

```bash
curl -s -w " %{http_code}\n" -H 'Content-Type: application/json' -H "X-Sandbox-Signature: $WSIG" -d "$WBODY" $B/webhooks/payments/sandbox
```

Verwacht: `{"data":{"received":true,"duplicate":true},…} 200`. Er wordt
niets opnieuw verwerkt.

**Gewijzigde body** met de oude handtekening:

```bash
curl -s -w " %{http_code}\n" -H 'Content-Type: application/json' -H "X-Sandbox-Signature: $WSIG" -d "${WBODY/payment.updated/refund.updated}" $B/webhooks/payments/sandbox
```

**Geen handtekening:**

```bash
curl -s -w " %{http_code}\n" -H 'Content-Type: application/json' -d "$WBODY" $B/webhooks/payments/sandbox
```

Verwacht: beide `webhook_signature_invalid … 401`.

```bash
docker compose exec mariadb mariadb -uticketos -pticketos-local-only ticketos -e "SELECT id, provider_event_id, claimed_event_id, signature_valid, processing_status, error_code FROM payment_webhook_events ORDER BY id DESC LIMIT 4; SELECT COUNT(*) AS tickets FROM tickets;"
```

Verwacht:

- de ongeldige pogingen staan op `rejected` met
  `signature_mismatch`/`signature_missing`;
- ze hebben geen `provider_event_id`, zodat ze het echte event nooit
  blokkeren;
- het aantal tickets is niet gestegen.

### 7.7 Pdf en e-mail

De pdf-link is een tijdelijk ondertekende URL (30 minuten) uit de
orderresponse:

```bash
PDF=$(curl -s -H 'Accept: application/json' -H "X-Order-Token: $OTOKEN" $B/storefront/orders/$ORDER | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['attributes']['tickets_pdf_url'])"); curl -s -o /tmp/tickets.pdf -w "%{http_code} %{content_type}\n" "$PDF"
```

Verwacht: `200 application/pdf`. Zonder geldige handtekening geeft dezelfde
URL `403`:

```bash
curl -s -o /dev/null -w "%{http_code}\n" "${PDF%%\?*}"
```

```bash
curl -s http://localhost:8025/api/v1/messages | python3 -c "import json,sys;[print(m['Subject'], '->', m['To'][0]['Address'], 'bijlagen:', m['Attachments']) for m in json.load(sys.stdin)['messages']]"
```

Verwacht: een mail per betaalde bestelling met 1 bijlage.

### 7.8 Terugbetalingen (organisator)

```bash
TOKEN=$(curl -s -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"email":"owner.a@example.test","password":"TicketOS-demo-2026","device_name":"curl"}' $B/auth/tokens | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['access_token'])"); ORG_A=$(curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $B/me | python3 -c "import json,sys;print([m['organization']['id'] for m in json.load(sys.stdin)['data']['memberships'] if m['organization']['slug']=='demo-festival-a'][0])"); echo $ORG_A
```

```bash
TICKET1=$(curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $B/organizations/$ORG_A/orders/$ORDER | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['attributes']['tickets'][0]['id'])"); echo $TICKET1
```

**Gedeeltelijk** (één ticket):

```bash
curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-refund-001' -d "{\"ticket_ids\":[\"$TICKET1\"],\"reason\":\"Test gedeeltelijke refund\"}" $B/organizations/$ORG_A/orders/$ORDER/refunds | python3 -c "import json,sys;a=json.load(sys.stdin)['data']['attributes'];print(a['kind'],a['status'],a['amount_minor'])"
```

Verwacht: `order processing 7138`. Dat is de helft van € 142,76: het
ticket plus zijn aandeel in de kosten.

Retry met dezelfde key:

```bash
curl -s -D - -o /dev/null -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-refund-001' -d "{\"ticket_ids\":[\"$TICKET1\"],\"reason\":\"Test gedeeltelijke refund\"}" $B/organizations/$ORG_A/orders/$ORDER/refunds | grep -iE "^HTTP|idempotent"
```

Verwacht: `200 OK` en `Idempotent-Replayed: true`. Er komt geen tweede
terugbetaling bij.

Wacht enkele seconden:

```bash
curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $B/organizations/$ORG_A/orders/$ORDER | python3 -c "import json,sys;a=json.load(sys.stdin)['data']['attributes'];print(a['status'],[(r['status'],r['amount_minor']) for r in a['refunds']],[t['status'] for t in a['tickets']])"
```

Verwacht: `partially_refunded [('refunded', 7138)] ['refunded', 'active']`.

**Te veel terugbetalen:**

```bash
curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-refund-002' -d '{"amount_minor":99999999}' $B/organizations/$ORG_A/orders/$ORDER/refunds | python3 -c "import json,sys;print(json.load(sys.stdin)['error']['code'])"
```

Verwacht: `refund_exceeds_balance`.

**Rest volledig terugbetalen** (geen `amount_minor` en geen `ticket_ids`):

```bash
curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-refund-003' -d '{"reason":"Rest terugbetalen"}' $B/organizations/$ORG_A/orders/$ORDER/refunds | python3 -c "import json,sys;a=json.load(sys.stdin)['data']['attributes'];print(a['kind'],a['status'],a['amount_minor'])"
```

Wacht enkele seconden:

```bash
curl -s -H "Authorization: Bearer $TOKEN" -H 'Accept: application/json' $B/organizations/$ORG_A/orders/$ORDER | python3 -c "import json,sys;a=json.load(sys.stdin)['data']['attributes'];print(a['status'],[(p['status'],p['refunded_minor']) for p in a['payments']],[t['status'] for t in a['tickets']])"
```

Verwacht: `refunded [('paid', 14276)] ['refunded', 'refunded']`.

### 7.9 Rechten en tenantisolatie

Organisatie B leest een bestelling van A:

```bash
TOKEN_B=$(curl -s -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"email":"owner.b@example.test","password":"TicketOS-demo-2026","device_name":"curl"}' $B/auth/tokens | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['access_token'])"); curl -s -o /dev/null -w "%{http_code}\n" -H "Authorization: Bearer $TOKEN_B" -H 'Accept: application/json' $B/organizations/$ORG_A/orders/$ORDER
```

Verwacht: `404`.

Een verkoper van A wil terugbetalen:

```bash
TOKEN_S=$(curl -s -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"email":"seller.a@example.test","password":"TicketOS-demo-2026","device_name":"curl"}' $B/auth/tokens | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['access_token'])"); curl -s -o /dev/null -w "%{http_code}\n" -H "Authorization: Bearer $TOKEN_S" -H 'Accept: application/json' -H 'Content-Type: application/json' -H 'Idempotency-Key: demo-refund-x' -d '{"amount_minor":100}' $B/organizations/$ORG_A/orders/$ORDER/refunds
```

Verwacht: `403`.

### 7.10 Mislukt, geannuleerd en in behandeling

Voer dit blok uit (een kleine lus over de drie uitkomsten):

```bash
for OUTCOME in failed canceled pending; do K=$(python3 -c "import uuid;print(uuid.uuid4())"); R=$(curl -s -H 'Accept: application/json' -H 'Content-Type: application/json' -H "Idempotency-Key: $K" -d "${BODY/koper.curl/koper.$OUTCOME}" $B/storefront/checkout); O=$(echo "$R" | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['order']['id'])"); T=$(echo "$R" | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['access_token'])"); U=$(echo "$R" | python3 -c "import json,sys;print(json.load(sys.stdin)['data']['order']['attributes']['payment']['checkout_url'])"); docker compose exec -T app php artisan ticketos:sandbox-psp complete ${U##*/} $OUTCOME; sleep 5; curl -s -H 'Accept: application/json' -H "X-Order-Token: $T" $B/storefront/orders/$O | python3 -c "import json,sys;o=json.load(sys.stdin)['data']['attributes'];print('$OUTCOME ->', o['status'], o['payment']['status'], len(o['tickets']))"; done
```

Verwacht:

```
failed -> pending_payment failed 0
canceled -> pending_payment canceled 0
pending -> pending_payment pending 0
```

Bij geen enkele uitkomst worden tickets uitgegeven. De koper kan opnieuw
betalen zolang de reservatie (15 minuten) loopt. Daarna verloopt de
bestelling en komt de voorraad vrij.

### 7.11 Vangnetten handmatig

De scheduler draait deze commando's elke minuut. Je kunt ze ook zelf
starten:

```bash
docker compose exec app php artisan ticketos:payments-sync
```

```bash
docker compose exec app php artisan ticketos:orders-expire
```

```bash
docker compose exec app php artisan ticketos:sandbox-psp expire
```

Verwacht:

- `Synced N payment(s) and N refund(s).`: haalt de status van openstaande
  betalingen en terugbetalingen bij de PSP op;
- `Expired N order(s).`: onbetaalde bestellingen na hun deadline;
  voorraad vrij, PSP-betaling geannuleerd;
- `Expired N sandbox payment(s).`

## 8. Geautomatiseerde tests

Backend (370 tests, MariaDB `ticketos_testing` en Redis; je lokale data
blijft onaangeroerd):

```bash
docker compose exec app php artisan test
```

Verwacht: `370 passed`, in ongeveer 1 minuut.

Alleen Sprint 3 (commerce, webhooks en refunds):

```bash
docker compose exec app php artisan test tests/Feature/Commerce tests/Unit/Commerce
```

Concurrency met echte parallelle PHP-processen (Sprint 2 + 3):

```bash
docker compose exec app php artisan test --group=concurrency
```

Verwacht: `9 passed`, in ongeveer 30 seconden. De drie Sprint 3-scenario's
(`tests/Feature/Concurrency/ParallelPaymentTest.php`):

- 30 identieke webhooks tegelijk → 1 verwerkt, 29 duplicaat;
- 40 gemengde webhooks en status-syncs → precies één ticketuitgifte;
- 30 gelijktijdige refunds van € 10 op € 50 → 5 geslaagd en 25
  `refund_exceeds_balance`.

Frontend (lint, typecheck, unit tests en build):

```bash
docker compose exec frontend npm run check
```

Verwacht: exit 0. Tests: shared 45, storefront 12, organizer 13,
platform 4.

## 9. Logs

```bash
docker compose logs -f queue
```

Je ziet onder meer:

- `payment.created` en `payment.status_changed`;
- `order.paid` (met het aantal uitgegeven tickets);
- `payment_webhook.duplicate`;
- `refund.requested` en `refund.completed`.

Elke regel heeft een `correlation_id`. Er staan geen e-mailadressen,
QR-tokens, ordertokens of webhookgeheimen in de logs.

## 10. Opruimen

Stoppen (data blijft bewaard):

```bash
docker compose down
```

> **Let op:** `docker compose down -v` verwijdert ook alle volumes. Dat
> wist de volledige lokale MariaDB-database (alle organisaties, events,
> bestellingen en tickets), de Redis-data en de lokale S3-bestanden. Na
> `down -v` moet je opnieuw `migrate --seed` uitvoeren.

## 11. Problemen oplossen

| Symptoom | Oorzaak en oplossing |
|---|---|
| Na *Geslaagde betaling* blijft de status ±1 minuut op *Wachten op bevestiging* | De webhook komt niet aan. Controleer `TICKETOS_PAYMENT_WEBHOOK_BASE_URL=http://nginx` in `backend/.env` (zie §2) en of de `queue`-container draait. Herstart daarna: `docker compose up -d --force-recreate app queue scheduler`. |
| Status blijft altijd op *Wachten op bevestiging* | De `queue` en de `scheduler` draaien niet. Controleer met `docker compose ps`. |
| Checkout geeft `payment_error: payment_method_unavailable` | Er is geen sandbox-betaalaccount voor de route. Voer `docker compose exec app php artisan db:seed --class=DemoCommerceSeeder` uit. |
| `idempotency_key_invalid` bij checkout | De Idempotency-Key van een checkout moet een UUID zijn (zie §7.2). |
| `419` op de sandboxbetaalpagina via curl | Normaal: de pagina is CSRF-beveiligd. Gebruik de browser of `ticketos:sandbox-psp complete`. |
| Pdf-link geeft `403` | De ondertekende link is verlopen (30 minuten). Haal de bestelling opnieuw op voor een nieuwe link. |
| Geen mail in Mailpit | Kijk in `docker compose logs queue` en controleer of `MAIL_HOST=mailpit` in `backend/.env` staat. |
| `429 too_many_requests` | Rate limit: checkout 20 per minuut per IP (`TICKETOS_RATE_LIMIT_STOREFRONT_CHECKOUT_PER_MINUTE`). Wacht een minuut. |
| De organisatorpagina is even leeg na herladen | Normaal: de sessie wordt eerst hersteld (een `401` op `/me` in de console vóór het aanmelden is verwacht). |
