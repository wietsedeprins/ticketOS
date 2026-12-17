# PSP- en juridische afhankelijkheden

Status: open lijst na Sprint 3. Deze afhankelijkheden blokkeren het
activeren van **echte** betalingen, refunds en payouts. Zolang ze open
staan, blijft `payments.allow_live=false` en draait alleen de sandbox
(CLAUDE.md §7, ADR-0013 §4).

> Dit document is geen juridisch of fiscaal advies. Elke beslissing
> hieronder vraagt validatie door de producteigenaar en, waar vermeld,
> door een jurist, boekhouder of fiscalist en door de PSP.

## 1. Contractmodel en geldstromen (blokkerend)

| # | Beslissing | Opties | Gevolg voor de code |
| - | ---------- | ------ | ------------------- |
| 1.1 | Welke betaalroute(s) bij lancering? | A: TicketOS-platformaccount; B: eigen PSP-account van de organisator; beide | Is al configureerbaar per organisatie (`payment_route`). Route A vraagt de meeste juridische structuur. |
| 1.2 | Bewaart TicketOS bij route A klantengeld of stort het door? | Marketplace/split-payments van de PSP (geld gaat rechtstreeks naar de organisator) of TicketOS als tussenpersoon | CLAUDE.md §7: geen model waarin TicketOS geld vasthoudt of doorstort zonder goedgekeurde structuur. Een split-payment (bv. Mollie Connect / Stripe Connect) is waarschijnlijk vereist. |
| 1.3 | Vergunning of statuut | PSP-agentschap, uitzondering voor handelsagenten (PSD2), of gereguleerde partner | Een jurist moet dit valideren vóór live. |
| 1.4 | Wie is "merchant of record" tegenover de koper? | Organisator of TicketOS | Bepaalt factuurafzender, btw-plicht en de vermeldingen op de bevestiging. |
| 1.5 | Wie draagt chargebacks, disputes en PSP-kosten? | Organisator, TicketOS of verdeeld | Nodig voor de ledger en commissies (Sprint 5). |

## 2. PSP-keuze en toegang (blokkerend voor een adapter)

| # | Nodig | Status |
| - | ----- | ------ |
| 2.1 | Gekozen PSP (Mollie is kandidaat, niet definitief) | Open |
| 2.2 | Sandbox/testaccount met API-sleutels | Open |
| 2.3 | Platform-/partneraccount voor route A (bv. Mollie Connect, OAuth-onboarding van organisatoren) | Open |
| 2.4 | Webhook-authenticatie van de PSP. Mollie stuurt bv. geen signature, maar alleen een ID. Daarom halen we de status altijd zelf op (al zo gebouwd). | Gedocumenteerd |
| 2.5 | Ondersteunde betaalmethoden (Bancontact, Payconiq, kaarten, iDEAL…) en valuta (nu alleen EUR) | Open |
| 2.6 | Refund-limieten en -termijnen van de PSP, en gedeeltelijke refunds | Open |
| 2.7 | Opslag van PSP-secrets in een secret manager (niet in `.env`) | Open: infrastructuur |

Een concrete adapter = een nieuwe implementatie van
`App\Domain\Payments\Contracts\PaymentProvider` + registratie in
`PaymentProviders` + contracttests op basis van de sandbox van de PSP.
De businesslogica verandert niet.

## 3. Fiscaal en facturatie

| # | Vraag | Opmerking |
| - | ----- | --------- |
| 3.1 | Btw-tarief op tickets per evenementtype en land | Nu configureerbaar per organisatie (`ticket_tax_rate_bp`). De platformdefault is 0. Een fiscalist moet de tarieven valideren. |
| 3.2 | Btw op servicekosten | Configureerbaar (`service_fee_tax_rate_bp`). Hangt af van 1.4. |
| 3.3 | Facturen/creditnota's: wie, wanneer, nummering | Sprint 5. Order-snapshots bevatten al de nodige bedragen. |
| 3.4 | Bewaartermijn van boekhoudkundige stukken | Bepaalt anonimisering versus bewaren van orders (zie §5). |

## 4. Domeinen en TLS

| # | Vraag |
| - | ----- |
| 4.1 | Definitief platformdomein en CNAME-target (`TICKETOS_STOREFRONT_CNAME_TARGET`) |
| 4.2 | Edge proxy en CA (Caddy + Let's Encrypt aanbevolen, zie `docs/DNS_TLS.md`) |
| 4.3 | Voorwaarden voor organisatoren over eigen domeinen (misbruik, phishing) |

## 5. Consumentenrecht en GDPR

| # | Vraag | Status in code |
| - | ----- | -------------- |
| 5.1 | Ticketvoorwaarden en annuleringsbeleid per organisator | Eventvoorwaarden worden getoond. De koper moet ze aanvaarden (`terms_accepted`). |
| 5.2 | Herroepingsrecht. Voor vrijetijdsdiensten met een vaste datum geldt in de EU doorgaans een uitzondering. | Juridisch te bevestigen en te vermelden in de checkout. |
| 5.3 | Verwerkersovereenkomst tussen TicketOS (verwerker) en de organisator (verantwoordelijke) | Open, juridisch |
| 5.4 | Marketing-opt-in voor de organisator | Gebouwd: nooit standaard aan; vastgelegd met purpose, bron, policyversie en tijdstip (`TICKETOS_CONSENT_POLICY_VERSION`). |
| 5.5 | Bewaartermijnen voor klant-, order- en webhookpayloads | Open. Webhookpayloads bevatten in de sandbox geen persoonsgegevens; bij een echte PSP opnieuw te beoordelen. |

## 6. Wat al veilig staat (ongeacht de keuzes hierboven)

- Live-modus is technisch geblokkeerd (`allow_live=false`). De sandbox
  staat uit bij `APP_ENV=production`.
- PSP-status is leidend: webhook-signature, unieke event-ID's,
  server-side fetch.
- Er is geen dubbele ticketuitgifte en geen over-refund. Beide zijn
  getest onder echte concurrency.
- Bedragen zijn integer minor units en snapshots per orderregel.
- Webhooksecrets worden versleuteld opgeslagen en nooit teruggegeven.
