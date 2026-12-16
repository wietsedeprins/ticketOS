import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import MarketplacePage from '../src/pages/MarketplacePage.vue'
import StorePage from '../src/pages/StorePage.vue'
import { brandingStyle } from '../src/branding'
import { i18n } from '../src/i18n'
import { isCustomDomain } from '../src/router'
import { event, json, mountAt } from './helpers'

describe('marketplace and organizer store', () => {
  beforeEach(() => {
    i18n.global.locale.value = 'en'
  })
  afterEach(() => vi.unstubAllGlobals())

  it('lists marketplace events linking to the marketplace channel', async () => {
    const fetchMock = vi.fn<typeof fetch>().mockResolvedValue(json([event()], 200, { page: { limit: 25, next_cursor: null } }))
    vi.stubGlobal('fetch', fetchMock)

    const { wrapper } = await mountAt(MarketplacePage, '/')
    await flushPromises()

    expect(fetchMock.mock.calls[0]![0]).toBe('/api/v1/storefront/events')
    const link = wrapper.find('[data-test="event-link-summer"]')
    expect(link.attributes('href')).toBe('/o/org-a/e/summer?channel=marketplace')
    expect(wrapper.text()).toContain('Summer Fest')
    expect(wrapper.text()).toContain('by Org A')
  })

  it('shows an empty state', async () => {
    vi.stubGlobal('fetch', vi.fn<typeof fetch>().mockResolvedValue(json([])))
    const { wrapper } = await mountAt(MarketplacePage, '/')
    await flushPromises()
    expect(wrapper.find('[data-test="empty"]').exists()).toBe(true)
  })

  it('renders the organizer store with validated branding colours only', async () => {
    vi.stubGlobal('fetch', vi.fn<typeof fetch>().mockResolvedValue(json({
      organization: { slug: 'org-a', name: 'Org A Shop', branding: { tagline: 'Hello', primary_color: '#112233', accent_color: 'red;background:url(x)', support_email: null } },
      events: [event()],
    })))

    const { wrapper } = await mountAt(StorePage, '/o/org-a', { org: 'org-a' })
    await flushPromises()

    expect(wrapper.find('[data-test="store-name"]').text()).toBe('Org A Shop')
    const style = wrapper.find('[data-test="store"]').attributes('style') ?? ''
    expect(style).toContain('--shop-primary: #112233')
    expect(style).not.toContain('url(')
    expect(wrapper.find('[data-test="event-link-summer"]').attributes('href')).toBe('/o/org-a/e/summer')
  })

  it('only accepts #rrggbb colours as branding', () => {
    expect(brandingStyle({ tagline: null, primary_color: '#abcdef', accent_color: '#ABCDEF', support_email: null })).toEqual({ '--shop-primary': '#abcdef', '--shop-accent': '#ABCDEF' })
    expect(brandingStyle({ tagline: null, primary_color: 'javascript:alert(1)', accent_color: '#fff', support_email: null })).toEqual({})
    expect(brandingStyle(null)).toEqual({})
  })

  it('treats unknown host names as custom domains', () => {
    expect(isCustomDomain('localhost')).toBe(false)
    expect(isCustomDomain('127.0.0.1')).toBe(false)
    expect(isCustomDomain('tickets.example.test')).toBe(true)
  })
})
