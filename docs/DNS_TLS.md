# Eigen domeinen, DNS en TLS voor organisatorwebshops

Status: Sprint 3, zie ADR-0013 §8. Dit document beschrijft hoe een
organisator zijn webshop op een eigen (sub)domein krijgt, zoals
`tickets.voorbeeldfestival.be`. Het beschrijft ook hoe het platform
TLS-certificaten veilig uitgeeft.

## 1. Overzicht

```
koper ──HTTPS──▶ tickets.voorbeeldfestival.be  (CNAME → shops.<platformdomein>)
                    │
                    ▼
            edge proxy (TLS-terminatie, on-demand certificaten)
                    │  vraagt eerst: GET /api/v1/storefront/domains/tls-allowed?domain=…
                    ▼
            storefront-app (Vue)  ──▶  GET /api/v1/storefront/domains/resolve?host=…
                                        → slug van de organisator → webshop
```

## 2. Stappen voor de organisator

1. **Domein toevoegen.** In de organisator-API (`POST
   /organizations/{org}/domains`, recht `organization.update`) met
   bijvoorbeeld `{"domain": "tickets.voorbeeldfestival.be"}`. De status is
   dan `pending`. Het antwoord bevat de DNS-records die de organisator
   moet publiceren:

   | Type  | Naam                                     | Waarde                                 |
   | ----- | ---------------------------------------- | -------------------------------------- |
   | CNAME | `tickets.voorbeeldfestival.be`           | `TICKETOS_STOREFRONT_CNAME_TARGET`     |
   | TXT   | `_ticketos.tickets.voorbeeldfestival.be` | `ticketos-verify=<token uit de API>`   |

2. **Records publiceren** bij de DNS-provider van de organisator.

3. **Verifiëren.** Dat kan op twee manieren:
   - `POST /organizations/{org}/domains/{domain}/verify`;
   - de scheduler doet het automatisch (`ticketos:domains-verify`, elke
     5 minuten).

   Het resultaat:
   - Wordt het TXT-record gevonden, dan wordt het domein `verified`.
   - Verdwijnt het record later, dan wordt een geverifieerd domein
     `failed`. Het wordt dan niet meer geserveerd en er worden geen
     nieuwe certificaten uitgegeven.

4. **Verwijderen.** `DELETE /organizations/{org}/domains/{domain}`
   stopt de routering meteen.

## 3. Regels en beveiliging

- **Alleen geverifieerde domeinen.** Alleen een domein met status
  `verified` van een **actieve** organisatie resolvet. Al het andere
  geeft `404`.
- **Eén eigenaar per domein.** Een domein kan maar bij één organisatie
  horen (unieke index). Een poging van een andere organisatie geeft
  `409 domain_taken`. Dat antwoord zegt niet bij wie het domein hoort,
  zodat niemand domeinen kan aftasten.
- **Gereserveerde hosts.** De platformhosts zelf kunnen niet geclaimd
  worden, en hun subdomeinen ook niet (`422 domain_reserved`). Het gaat
  om:
  - `TICKETOS_STOREFRONT_HOSTS`;
  - `TICKETOS_STOREFRONT_CNAME_TARGET`;
  - de host van `APP_URL`.
- **Geen wildcard-certificaten.** Elk certificaat wordt per domein
  aangevraagd. Vóór de uitgifte vraagt de edge proxy
  `GET /api/v1/storefront/domains/tls-allowed?domain=<host>`: `200`
  betekent toegestaan, `404` betekent geweigerd. Zo kan niemand
  certificaten laten aanvragen voor willekeurige hostnamen (misbruik
  van rate limits bij de CA).
- **Branding.** Branding op een eigen domein is beperkt tot gevalideerde
  kleuren en teksten. Organisator-HTML/CSS wordt nooit geladen.
- **Cookies.** Cookies van het platform worden niet gedeeld met
  organisatordomeinen. De checkout op een eigen domein werkt zonder
  sessiecookie: het order-access-token staat in `sessionStorage`.
- **Audit.** Elke toevoeging en verwijdering komt in het auditlog
  (`domain.added`, `domain.removed`). Verificatiepogingen worden
  gelogd zonder persoonsgegevens.

## 4. Productieopzet (aanbeveling, nog niet uitgerold)

De lokale Docker-stack heeft geen edge proxy met TLS. Voor productie
raden we aan:

- **Caddy** (of een gelijkwaardige proxy, zoals Traefik of een
  cert-manager-oplossing) met *on-demand TLS*:

  ```caddyfile
  {
      on_demand_tls {
          ask http://nginx/api/v1/storefront/domains/tls-allowed
      }
  }

  https:// {
      tls {
          on_demand
      }
      reverse_proxy storefront:80
  }
  ```

  Caddy roept `ask` aan met `?domain=<host>`. Alleen bij `200` vraagt
  hij een certificaat aan bij Let's Encrypt of ZeroSSL.

- **HSTS** alleen op platformdomeinen. Op organisatordomeinen zetten we
  het niet, omdat we niet weten of de organisator het voor het hele
  domein wil.
- **Monitoring** op mislukte certificaataanvragen, verlopen
  certificaten en domeinen die van `verified` naar `failed` gaan.
- **DNS-resolver.** De backend gebruikt `dns_get_record` (interface
  `DnsTxtResolver`). In productie hoort daar een betrouwbare resolver
  achter. In tests is de interface vervangen door een fake.

Open beslissingen (zie `docs/PSP_LEGAL_DEPENDENCIES.md` §4):
- het definitieve platformdomein en de CNAME-target;
- de CA-keuze;
- het hostingplatform van de edge proxy.

## 5. Lokaal testen

Echte DNS en TLS zijn lokaal niet beschikbaar. Je kunt wel testen:

```bash
# Domein toevoegen als owner van org A (sessie of token nodig), daarna:
docker compose exec app php artisan ticketos:domains-verify      # verwacht: pending (geen TXT)
curl -s "http://localhost:8080/api/v1/storefront/domains/tls-allowed?domain=tickets.example.test" -o /dev/null -w "%{http_code}\n"   # 404
```

De geautomatiseerde tests bewijzen het verloop met een fake
DNS-resolver: `pending → verified → failed`, resolve, `tls-allowed`,
gereserveerde hosts en cross-tenant isolatie
(`tests/Feature/Commerce/CommerceTenantIsolationTest.php` en
`StorefrontCatalogTest.php`).
