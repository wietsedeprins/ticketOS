import { createI18n } from 'vue-i18n'
import en from './messages/en'
import fr from './messages/fr'
import nl from './messages/nl'

export const SUPPORTED_LOCALES = ['nl', 'fr', 'en'] as const
export type SupportedLocale = (typeof SUPPORTED_LOCALES)[number]

export const messages = { nl, fr, en }

function isSupported(value: string): value is SupportedLocale {
  return (SUPPORTED_LOCALES as readonly string[]).includes(value)
}

/** Picks the first supported browser language, falling back to Dutch. */
export function detectLocale(languages: readonly string[] = globalThis.navigator?.languages ?? []): SupportedLocale {
  for (const language of languages) {
    const base = language.toLowerCase().split('-')[0] ?? ''
    if (isSupported(base)) return base
  }
  return 'nl'
}

export function createTicketosI18n(locale: SupportedLocale = detectLocale()) {
  return createI18n({
    legacy: false,
    locale,
    fallbackLocale: 'en',
    messages,
  })
}
