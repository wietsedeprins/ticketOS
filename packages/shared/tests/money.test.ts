import { describe, expect, it } from 'vitest'
import { formatEventTime, formatMoney, parseMoneyToMinor } from '../src/money'

describe('parseMoneyToMinor', () => {
  it.each([
    ['12', 1200], ['12.5', 1250], ['12,50', 1250], ['0', 0], ['0.07', 7], [' 69,00 ', 6900], ['19.99', 1999],
  ])('parses %s', (input, expected) => {
    expect(parseMoneyToMinor(input)).toBe(expected)
  })

  it.each(['', '-1', '1.234', '1,2,3', '1.000,00', 'abc', '12.', '.5', '1e3'])('rejects %s', (input) => {
    expect(parseMoneyToMinor(input)).toBeNull()
  })

  it('avoids floating point drift', () => {
    // 0.29 * 100 is 28.999999999999996 in floating point.
    expect(parseMoneyToMinor('0.29')).toBe(29)
    expect(parseMoneyToMinor('1.15')).toBe(115)
  })
})

describe('formatting', () => {
  it('formats minor units', () => {
    expect(formatMoney(6900, 'EUR', 'en')).toBe('€69.00')
  })

  it('formats times in the event zone', () => {
    expect(formatEventTime('2027-07-10T16:00:00+00:00', 'Europe/Brussels', 'en-GB')).toContain('18:00')
    expect(formatEventTime(null, 'UTC', 'en')).toBe('—')
  })
})
