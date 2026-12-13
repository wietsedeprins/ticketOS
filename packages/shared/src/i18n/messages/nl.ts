import type en from './en'

export default {
  app: {
    storefront: 'TicketOS Tickets',
    organizer: 'TicketOS Organisatorportaal',
    platform: 'TicketOS Platformconsole',
    tagline: 'Ticketing voor evenementen van elke omvang.',
  },
  common: {
    language: 'Taal',
    retry: 'Opnieuw proberen',
    loading: 'Laden…',
  },
  status: {
    title: 'Systeemstatus',
    operational: 'API is operationeel',
    unreachable: 'De API is momenteel niet bereikbaar.',
    errorWithReference: 'Er ging iets mis. Referentie: {id}',
    version: 'API-versie {version}',
  },
  placeholder: {
    storefront: 'De marktplaats en organisatorwebshops worden gebouwd vanaf Sprint 3.',
    organizer: 'Beheer van evenementen, tickets en teams volgt vanaf Sprint 1.',
    platform: 'Platformbeheer volgt in Sprint 5.',
  },
} satisfies typeof en
