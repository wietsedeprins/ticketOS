# TicketOS --- Product Requirements Document (PRD)

**Status:** Definitieve productbasis voor ontwerp en ontwikkeling\
**Product:** TicketOS\
**Markt:** België/EU bij lancering; uitbreidbaar naar internationaal\
**Talen:** Nederlands, Frans en Engels\
**Valuta:** EUR bij lancering, multi-currency-ready\
**Commercieel model:** Hybride SaaS-abonnement +
commissie/transactiekosten

## 1. Productvisie

TicketOS is een modulair, multi-tenant ticketingplatform voor
organisatoren van fuiven, clubs, festivals, concerten en grotere
evenementen. Het platform ondersteunt ticketverkoop via meerdere
kanalen, toegangscontrole, organisatorbeheer, financiële afhandeling en
koppelingen met andere event- en kassasystemen.

TicketOS bestaat uit: - een centrale TicketOS-marktplaats; - een eigen
verkoopomgeving per organisator, met eigen branding en domeinnaam; -
API-verkoop via externe kanalen en partners; - een organisatorportaal; -
een centraal platformbeheer; - één gecombineerde mobiele app voor
bezoekers en operationele rollen; - een publieke en partnergerichte API.

Alle verkoopkanalen gebruiken dezelfde voorraad-, reservatie- en
orderengine. Dit is een kernvereiste om oververkoop te voorkomen.

## 2. Doelgroepen en gebruikersrollen

### 2.1 Doelgroepen

-   Kleine organisatoren: fuiven, clubavonden en lokale evenementen.
-   Middelgrote organisatoren: concerten, festivals en meerdaagse
    evenementen.
-   Professionele organisatoren en locaties.
-   Externe ticketverkopers, partners en integratiepartners.
-   Bezoekers en ticketkopers.

### 2.2 Rollen

**Bezoekers:** tickets ontdekken, bestellen, betalen, bewaren,
overdragen en tonen.

**Organisatorrollen:** Organization Owner, Organization Admin, Event
Manager, Finance Manager, Marketing Manager, Ticket Seller, Access
Supervisor, Scanner en External Partner. Gebruikers kunnen meerdere
rollen hebben en rechten kunnen per organisatie en evenement worden
afgebakend.

**Platformrollen:** Platform Superadmin, Support Agent, Finance
Operations, Risk/Fraud Operator en Technical Operator. Privileged access
wordt beperkt en volledig geaudit.

## 3. Productprincipes

1.  Multi-tenant vanaf dag één.
2.  Eén centrale ticketvoorraad voor alle verkoopkanalen.
3.  Financiële transacties zijn traceerbaar en idempotent.
4.  Organisatorgegevens zijn strikt geïsoleerd.
5.  API-first: kernfunctionaliteit is via versioned API beschikbaar.
6.  Online is de normale scanmodus; beperkte offline noodmodus is
    beschikbaar.
7.  Beveiliging, privacy en auditability zijn ingebouwde
    productvereisten.
8.  Modulair monolithisch starten; geen voortijdige microservices.
9.  White-label en eigen domeinen zijn voorzien.
10. Integraties overschrijden geen gedeelde databasegrenzen.

## 4. Functionele scope

### 4.1 Organisaties en accounts

-   Organisatie registreren en activeren.
-   Organisatieprofiel, bedrijfsgegevens, facturatiegegevens en
    contactpersonen beheren.
-   Meerdere gebruikers per organisatie.
-   Rollen en permissies configureren.
-   Gebruikers uitnodigen, blokkeren en intrekken.
-   Partner- en verkopersaccounts beheren.
-   Organisatiebranding, logo, kleuren, domeinen en verkoopvoorwaarden
    beheren.
-   Organisatie-instellingen voor taal, tijdzone, valuta, btw en
    verkoopbeleid.

### 4.2 Evenementbeheer

-   Eenmalige, terugkerende en meerdaagse evenementen.
-   Locatie, capaciteit, datum, tijdzone, deuren/openingsuren en
    beschrijving.
-   Publicatie- en verkoopstatussen: draft, scheduled, published,
    sales_paused, sold_out, completed, cancelled.
-   Meerdere ticketcategorieën, verkoopfasen en toegangsgebieden.
-   Evenementduplicatie en templates.
-   Evenementmedewerkers en toegangsrechten.
-   Event-level rapportering en audit trail.

### 4.3 Tickettypes en prijsregels

Ondersteunde types: - gratis registratie; - standaard, early bird,
regular en late bird; - VIP, backstage en premium; - groepstickets en
combitickets; - dag- en weekendtickets; - seizoenstickets en
abonnementen; - gepersonaliseerde tickets op naam; - memberships en
presale-toegang; - dynamische prijzen.

Ticketconfiguratie omvat naam, beschrijving, capaciteit, prijs,
btw-code, verkoopvenster, maximum per bestelling, minimum/maximum per
koper, toegangszone, overdraagbaarheid, terugbetalingsbeleid en
eventuele personalisatievelden.

### 4.4 Verkoopkanalen en storefront

-   Centrale TicketOS-marktplaats.
-   Organisatorwebshop op TicketOS-subdomein.
-   Eigen domeinnaam en white-label branding.
-   Externe verkoop via API en partneraccounts.
-   Mogelijkheid tot fysieke verkoop via POS-integratie of API.
-   Promotiecodes, presales, verborgen tickettypes en toegangscodes.
-   Meertalige productpagina's.
-   Toegankelijke, mobielvriendelijke checkout.
-   Alle kanalen gebruiken dezelfde inventory service.

### 4.5 Orders en voorraad

Orderflow: 1. Klant selecteert tickets. 2. Backend controleert
beschikbaarheid. 3. Voorraad wordt atomair tijdelijk gereserveerd. 4.
Order en payment intent worden aangemaakt. 5. PSP-resultaat wordt
server-side bevestigd. 6. Bij succesvolle betaling worden tickets
uitgegeven. 7. Bij mislukking of verlopen reservatie wordt voorraad
vrijgegeven.

Vereisten: - Atomische voorraadmutaties en database locking. -
Configureerbare reservatieduur. - Idempotency keys voor order- en
betaalacties. - Geen ticketuitgifte op basis van uitsluitend een
browserredirect. - Expiry worker voor verlopen reservaties. - Maxima per
order en per klant. - Bescherming tegen gelijktijdige aankopen en
overselling. - Volledige orderstatushistoriek.

### 4.6 Ticketuitgifte en ticketbeheer

-   Unieke ticketidentificatie en QR-token.
-   QR bevat geen persoonsgegevens.
-   Ticketversies en intrekbare tokens.
-   Tickettransfer met intrekking van oude token en uitgifte van nieuwe
    token.
-   Ticket annuleren, terugbetalen of blokkeren.
-   Ticket opnieuw versturen en downloaden.
-   Ticket op naam en personalisatie.
-   Ticketstatussen: pending, active, transferred, revoked, refunded,
    checked_in, expired.
-   Ticket PDF en mobiele wallet-ready architectuur.

### 4.7 Betalingen en financiële afhandeling

Hybride betalingsmodel: - **Model A:** TicketOS-geïnitieerde PSP-flow
met organisatoruitbetaling, uitsluitend wanneer de gekozen PSP- en
juridische structuur dit ondersteunt. - **Model B:** organisator
ontvangt rechtstreeks via eigen PSP-account. - Model kan per organisator
of contract worden ingesteld.

Financiële functionaliteiten: - PSP-provider abstraction. - Bancontact,
kaarten en relevante wallets via geschikte PSP. - Betalingspogingen en
webhookverwerking. - Terugbetalingen geheel of gedeeltelijk. -
Platformcommissie. - Configureerbare servicekosten voor koper. -
Configureerbare transactiekosten voor organisator. - Uitbetalingen en
payout-overzichten. - Automatische facturen en creditnota's. - Btw per
ticket en fee-component. - Financiële rapporten en boekhoudexports. -
Reconciliatie tussen orders, PSP, ledger en payouts.

Een double-entry ledger is de financiële bron van waarheid. Boekingen
zijn append-only; correcties gebeuren met tegenboekingen. Bedragen
worden opgeslagen als integer minor units (bv. eurocenten), met
expliciete currency-code.

### 4.8 Toegangscontrole

-   QR-scanning via mobiele app.
-   Meerdere ingangen en scanposten.
-   Realtime bezoekersaantallen.
-   Manuele ticketopzoeking.
-   Zones: algemeen, VIP, backstage en configureerbare zones.
-   Medewerkersbeheer en scannerrechten.
-   Dubbele scan- en fraudewaarschuwingen.
-   Ticket blokkeren of opnieuw activeren via geautoriseerde flow.
-   Scanlogs met toestel, gebruiker, tijdstip, ingang en resultaat.
-   Eventueel exit scanning later; niet in MVP verplicht.

### 4.9 Offline noodmodus

Online validatie is standaard. Bij verbindingsverlies kan een scanner
een vooraf gesynchroniseerde subset tickets lokaal valideren: -
versleutelde lokale opslag; - ondertekende, tijdsgebonden
scanconfiguratie; - lokale scanlogs; - lokale duplicate-detection op het
toestel; - synchronisatie zodra verbinding terug is; - conflictstatus
voor scans die offline op verschillende toestellen plaatsvonden.

**Beperking:** twee volledig offline toestellen kunnen elkaars nieuwe
scans niet onmiddellijk kennen. Het product moet dit expliciet tonen en
risico's beheersen met synchronisatie, beperkte offline vensters,
toesteltoewijzing per ingang/zone en duidelijke conflictbehandeling.
Geen garantie op globale dubbele-scanpreventie tijdens volledige
netwerkisolatie.

### 4.10 Klanten en marketing

-   Organisator beheert zijn klantenbestand en ticket-/ordergegevens.
-   Klantprofielen op basis van organisatorrelatie.
-   Toestemmingen en communicatievoorkeuren.
-   Promoties, kortingscodes en presale-lijsten.
-   Nieuwsbriefsegmenten en export.
-   Marketingcommunicatie alleen met passende rechtsgrond/toestemming.
-   Geen automatische opname van marktplaatsbezoekers in algemene
    TicketOS-marketing.

### 4.11 Organisatorrapportering

-   Verkoop per event, tickettype, kanaal en periode.
-   Voorraad en resterende capaciteit.
-   Conversie en checkout-funnel, waar meetbaar.
-   Check-in aantallen en bezoekers in het gebouw.
-   Refunds, fees, commissies en payouts.
-   Exports naar CSV en boekhoudformaten.
-   Realtime operationeel dashboard.

### 4.12 Platformbeheer en supportmodus

Superadmin kan organisaties, evenementen, gebruikers, transacties,
commissies, abonnementen, scanners, API-integraties en
platforminstellingen beheren.

Supportmodus: - expliciete reden verplicht; - operatoridentiteit en
organisatie vastleggen; - begin- en eindtijd; - zichtbare
supportcontext; - alle uitgevoerde acties en gewijzigde gegevens
auditen; - financiële acties vereisen bijkomende permissie en
bevestiging; - geen mogelijkheid om auditlogs te wijzigen of te
omzeilen.

### 4.13 Abonnementen en platforminkomsten

-   SaaS-plannen en planlimieten.
-   Hybride prijsmodel: vaste abonnementsprijs plus commissie of
    transactiekosten.
-   Configuratie per contract/organisator.
-   Gratis proefperiode of instapplan indien commercieel gewenst.
-   Facturatie van platformdiensten.
-   Usage metrics en planoverschrijdingen.

### 4.14 Mobiele app

Eén Flutter-app voor iOS en Android met rolgebaseerde schermen: -
bezoeker: tickets, profiel, transfers en eventinformatie; - scanner:
QR-scanning, validatie en offline noodmodus; - medewerker: operationeel
eventoverzicht; - eventmanager: live dashboard en toegangscontrole; -
organisator: kerncijfers en beheerfuncties.

De app toont uitsluitend functies waarvoor de aangemelde gebruiker
rechten heeft.

## 5. Integraties

### 5.1 EventOS

TicketOS blijft een zelfstandig product met eigen backend, database en
deployment. Koppelingen: - ticket gekocht → bezoeker/ticketreferentie
beschikbaar voor EventOS; - ticket gescand → toegangsstatus delen; -
VIP/backstage-ticket → zone- of entitlementinformatie; - ticket
terugbetaald of ingetrokken → rechten synchroniseren; - cashless account
koppelen via expliciete externe referentie; - eventafsluiting →
rapportagedata.

### 5.2 HorecaPOS

-   ticketstatus of eventcontext beschikbaar aan POS;
-   order-/klantreferenties via API;
-   eventuele ticketverkoop aan POS-kassa;
-   geen gedeelde database;
-   externe referenties en idempotency keys verplicht.

### 5.3 Externe partners

-   partner API-credentials;
-   scopes en rate limits;
-   webhook subscriptions;
-   verkoopkanaal- en partneridentificatie;
-   afgesproken voorraadallocaties indien nodig.

## 6. Niet-functionele vereisten

  -----------------------------------------------------------------------
  Domein                              Vereiste
  ----------------------------------- -----------------------------------
  Beschikbaarheid                     Ontwerpdoel 99,9% voor kern-API, na
                                      productiehardening

  Schaal                              Startdoel 10--100 organisatoren;
                                      architectuur uitbreidbaar

  Performance                         P95 API-read \< 500 ms als
                                      richtdoel; kritieke flows meten

  Security                            OWASP-principes, MFA voor
                                      privileged accounts, secrets
                                      management

  Privacy                             GDPR-by-design, dataminimalisatie
                                      en bewaartermijnen

  Isolatie                            Tenant-isolatie op elke
                                      organisatorgebonden query en
                                      mutatie

  Betrouwbaarheid                     Idempotente betalingen, webhooks en
                                      voorraadmutaties

  Audit                               Onveranderbare auditregistratie
                                      voor gevoelige acties

  Lokalisatie                         NL/FR/EN, timezone-aware datums

  Toegankelijkheid                    WCAG 2.2 AA als productdoel voor
                                      storefront en portaal

  Observability                       Centrale logs, metrics, tracing en
                                      alerting

  Herstel                             Back-ups, restoretests en
                                      gedocumenteerde RPO/RTO
  -----------------------------------------------------------------------

## 7. GDPR en gegevensrollen

De organisator is doorgaans verwerkingsverantwoordelijke voor
ticketkopers, bezoekers, orders en eventcommunicatie. TicketOS treedt
voor deze verwerkingen doorgaans op als verwerker onder een
verwerkersovereenkomst. TicketOS kan zelfstandig
verwerkingsverantwoordelijke zijn voor eigen platformaccounts,
beveiliging, facturatie en wettelijke verplichtingen.

Vereisten: - DPA/verwerkersovereenkomst; - privacyverklaringen per
relevante verwerking; - consentregistratie met tijdstip, bron en
versie; - export, rectificatie, verwijdering of anonimisering volgens
wettelijke bewaarplichten; - bewaartermijnen per gegevenscategorie; -
tenant-isolatie; - geen ongeoorloofde cross-tenant marketing.

## 8. MVP en fasering

### Foundation / Sprint 0

-   repository, CI, Docker en lokale ontwikkelomgeving;
-   Laravel API skeleton en Vue app skeleton;
-   Flutter app skeleton;
-   databaseconventies, logging, auditfundament;
-   architectuurdocumenten en security baseline.

### Sprint 1 --- Identity & Organizations

-   authenticatie, organisaties, memberships;
-   rollen en permissions;
-   tenant isolation;
-   supportmodus en audit.

### Sprint 2 --- Events & Ticket Engine

-   events, tickettypes, verkoopvensters;
-   inventory, reservations en orderbasis;
-   atomische voorraadcontrole.

### Sprint 3 --- Storefront & Payments

-   centrale en organisatorstorefront;
-   checkout;
-   eerste PSP-integratie na providerkeuze;
-   webhookverwerking, ticketuitgifte en refunds.

### Sprint 4 --- Access & Mobile

-   scanner app;
-   online validatie;
-   beperkte offline noodmodus;
-   scanlogs en realtime tellers.

### Sprint 5 --- Finance & Platform

-   ledger, commissies, payouts, facturen;
-   platformbeheer en abonnementen;
-   rapportering en reconciliatie.

### Sprint 6 --- Marketplace & Integrations

-   marketplace discovery;
-   eigen domeinen en white-label;
-   EventOS- en horecaPOS-koppelingen;
-   externe partner API.

## 9. Acceptatiecriteria op productniveau

-   Een organisator kan een event en tickettypes publiceren.
-   Tickets kunnen gelijktijdig via marktplaats, organisatorwebshop en
    API verkocht worden zonder overselling.
-   Een ticket wordt pas actief na server-side bevestigde betaling of
    expliciete gratis orderbevestiging.
-   Een QR-token kan niet opnieuw worden gebruikt na transfer of
    intrekking.
-   Een scan levert online een eenduidig validatieresultaat op en wordt
    geaudit.
-   Offline scans worden lokaal gelogd en later gesynchroniseerd met
    conflictstatussen.
-   Een organisator kan uitsluitend eigen tenantdata raadplegen.
-   Financiële totalen zijn reconcilieerbaar met PSP-transacties en
    ledger.
-   Elke supportactie is herleidbaar tot een operator en reden.
-   EventOS en horecaPOS integreren via API/webhooks zonder
    databasekoppeling.

## 10. Open beslissingen vóór productie

De productbasis is vastgelegd, maar volgende keuzes moeten vóór live
financiële verwerking of publieke lancering formeel worden
goedgekeurd: - PSP en juridische payout-structuur per land. - Juridische
rolverdeling en contracten. - Exacte btw- en facturatieregels per
verkoopmodel. - Tickettransfer- en refundbeleid per organisator. -
Concrete SLA, RPO/RTO en hostingprovider. - Offline scanvenster en
conflictbeleid. - Resale/doorverkoop: technisch voorbereiden, pas
activeren na beleids- en fraudekader.
