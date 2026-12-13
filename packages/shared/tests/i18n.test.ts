import { describe, expect, it } from 'vitest'
import { detectLocale, messages, SUPPORTED_LOCALES } from '../src/i18n'

function keys(value: unknown, prefix = ''): string[] {
  if (typeof value !== 'object' || value === null) return [prefix]
  return Object.entries(value).flatMap(([k, v]) => keys(v, prefix ? `${prefix}.${k}` : k)).sort()
}

describe('i18n', () => {
  it('supports exactly NL, FR and EN', () => {
    expect([...SUPPORTED_LOCALES]).toEqual(['nl', 'fr', 'en'])
  })

  it('has identical message keys for every locale', () => {
    const reference = keys(messages.en)
    for (const locale of SUPPORTED_LOCALES) {
      expect(keys(messages[locale]), locale).toEqual(reference)
    }
  })

  it('detects the first supported browser language', () => {
    expect(detectLocale(['de-DE', 'fr-BE', 'en'])).toBe('fr')
    expect(detectLocale(['EN-gb'])).toBe('en')
    expect(detectLocale(['de'])).toBe('nl')
    expect(detectLocale([])).toBe('nl')
  })
})
