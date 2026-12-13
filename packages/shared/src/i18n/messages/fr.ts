import type en from './en'

export default {
  app: {
    storefront: 'TicketOS Billets',
    organizer: 'TicketOS Portail organisateur',
    platform: 'TicketOS Console plateforme',
    tagline: 'La billetterie pour les événements de toutes tailles.',
  },
  common: {
    language: 'Langue',
    retry: 'Réessayer',
    loading: 'Chargement…',
  },
  status: {
    title: 'État du système',
    operational: "L'API est opérationnelle",
    unreachable: "L'API n'est pas joignable pour le moment.",
    errorWithReference: "Une erreur s'est produite. Référence : {id}",
    version: "Version de l'API {version}",
  },
  placeholder: {
    storefront: 'La place de marché et les boutiques des organisateurs arrivent à partir du Sprint 3.',
    organizer: 'La gestion des événements, billets et équipes arrive à partir du Sprint 1.',
    platform: "L'administration de la plateforme arrive au Sprint 5.",
  },
} satisfies typeof en
