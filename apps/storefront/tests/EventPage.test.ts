import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import EventPage from '../src/pages/EventPage.vue'
import { i18n } from '../src/i18n'
import { errorJson, event, json, mountAt, order } from './helpers'

const detail = {
  event: event(),
  channel: 'organizer_store',
  ticket_types: [
    { id: 'tt-day', name: 'Day ticket', description: null, category: 'day', price_minor: 2500, currency: 'EUR', min_per_order: 1, max_per_order: 4, on_sale: true, availability: 'available' },
    { id: 'tt-gone', name: 'Sold out', description: null, category: 'vip', price_minor: 9900, currency: 'EUR', min_per_order: 1, max_per_order: null, on_sale: true, availability: 'sold_out' },
  ],
}

async function fillForm(wrapper: Awaited<ReturnType<typeof mountAt>>['wrapper']) {
  await wrapper.find('[data-test="qty-tt-day"]').setValue('2')
  await wrapper.find('[data-test="email"]').setValue('buyer@example.test')
  await wrapper.find('[data-test="first-name"]').setValue('Test')
  await wrapper.find('[data-test="last-name"]').setValue('Buyer')
  await wrapper.find('[data-test="terms"]').setValue(true)
}

describe('storefront EventPage checkout', () => {
  const assign = vi.fn()

  beforeEach(() => {
    i18n.global.locale.value = 'en'
    sessionStorage.clear()
    localStorage.clear()
    document.cookie = 'XSRF-TOKEN=test-token'
    vi.stubGlobal('location', { ...window.location, assign, hostname: 'localhost' })
    assign.mockReset()
  })
  afterEach(() => vi.unstubAllGlobals())

  it('sends only ids and quantities, stores the order token in sessionStorage and redirects to the PSP', async () => {
    const requests: { url: string; init?: RequestInit }[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      requests.push({ url, init })
      if (url.startsWith('/api/v1/storefront/organizations/')) return json(detail)
      return json({ order: order(), access_token: 'order-token-1', payment_error: null }, 201)
    }))

    const { wrapper } = await mountAt(EventPage, '/o/org-a/e/summer', { org: 'org-a', event: 'summer' })
    await flushPromises()
    expect(requests[0]!.url).toBe('/api/v1/storefront/organizations/org-a/events/summer?channel=organizer_store')
    expect(wrapper.find('[data-test="qty-tt-gone"]').attributes('disabled')).toBeDefined()

    await fillForm(wrapper)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    const checkout = requests.find((r) => r.url === '/api/v1/storefront/checkout')!
    const headers = checkout.init!.headers as Record<string, string>
    expect(headers['Idempotency-Key']).toMatch(/^[0-9a-f-]{36}$/)
    const body = JSON.parse(String(checkout.init!.body))
    expect(body).toEqual({
      organization: 'org-a', event_id: detail.event.id, channel: 'organizer_store', items: [{ ticket_type_id: 'tt-day', quantity: 2 }],
      promotion_code: null, buyer: { email: 'buyer@example.test', first_name: 'Test', last_name: 'Buyer' }, locale: 'en',
      organizer_marketing_opt_in: false, terms_accepted: true,
    })
    expect(JSON.stringify(body)).not.toMatch(/price|total|fee/)
    expect(sessionStorage.getItem('ticketos.order.01order00000000000000000000')).toBe('order-token-1')
    expect(localStorage.length).toBe(0)
    expect(assign).toHaveBeenCalledWith('http://psp.test/checkout/1')
  })

  it('requires at least one ticket before calling the server', async () => {
    const fetchMock = vi.fn(async () => json(detail))
    vi.stubGlobal('fetch', fetchMock)
    const { wrapper } = await mountAt(EventPage, '/o/org-a/e/summer', { org: 'org-a', event: 'summer' })
    await flushPromises()

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('[data-test="selection-error"]').exists()).toBe(true)
    expect(fetchMock).toHaveBeenCalledTimes(1)
  })

  it('shows server errors and starts a new attempt with a new key afterwards', async () => {
    const keys: string[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url.startsWith('/api/v1/storefront/organizations/')) return json(detail)
      if (url === '/api/v1/storefront/checkout') {
        keys.push((init!.headers as Record<string, string>)['Idempotency-Key']!)
        return errorJson('inventory_unavailable', 409, 'Not enough tickets left.')
      }
      return new Response(null, { status: 204 })
    }))
    const { wrapper } = await mountAt(EventPage, '/o/org-a/e/summer', { org: 'org-a', event: 'summer' })
    await flushPromises()
    await fillForm(wrapper)

    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(wrapper.find('[data-test="error-alert"]').text()).toContain('Not enough tickets left.')

    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(keys).toHaveLength(2)
    expect(keys[0]).not.toBe(keys[1])
    expect(assign).not.toHaveBeenCalled()
  })

  it('goes straight to the order page for a free order', async () => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (url.startsWith('/api/v1/storefront/organizations/')) return json(detail)
      return json({ order: order({ status: 'paid', is_free: true, total_minor: 0, payment: null }), access_token: 'tok', payment_error: null }, 201)
    }))
    const { wrapper, router } = await mountAt(EventPage, '/o/org-a/e/summer', { org: 'org-a', event: 'summer' })
    await flushPromises()
    await fillForm(wrapper)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(assign).not.toHaveBeenCalled()
    // The order page is lazy-loaded; navigation settles after the import.
    await vi.waitFor(() => expect(router.currentRoute.value.fullPath).toBe('/orders/01order00000000000000000000'))
  })
})
