/**
 * Money is integer minor units everywhere (CLAUDE.md §7). These helpers only
 * convert user input and format server amounts; they never compute prices.
 */

/**
 * Parses "12", "12.5", "12,50" into minor units (1250) without floating
 * point arithmetic. Returns null for anything else (negative, >2 decimals,
 * thousands separators, letters).
 */
export function parseMoneyToMinor(input: string): number | null {
  const match = /^(\d{1,9})(?:[.,](\d{1,2}))?$/.exec(input.trim())
  if (!match) return null
  const units = Number(match[1])
  const cents = Number((match[2] ?? '').padEnd(2, '0'))
  return units * 100 + cents
}

/** Formats minor units for display, e.g. 6900 EUR → "€ 69,00" in nl-BE. */
export function formatMoney(minor: number, currency: string, locale: string): string {
  return new Intl.NumberFormat(locale, { style: 'currency', currency }).format(minor / 100)
}

/** Formats a UTC ISO timestamp in the event's own timezone. */
export function formatEventTime(iso: string | null, timeZone: string, locale: string): string {
  if (!iso) return '—'
  return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short', timeZone }).format(new Date(iso))
}
