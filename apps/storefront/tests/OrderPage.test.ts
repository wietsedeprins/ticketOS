import { flushPromises } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import OrderPage from '../src/pages/OrderPage.vue'
import { i18n } from '../src/i18n'
import { json, mountAt, order } from './helpers'

const ID = '01order00000000000000000000'

describe('storefront OrderPage', () => {
  beforeEach(() => {
    i18n.global.locale.value = 'en'
    sessionStorage.clear()
    vi.useFakeTimers()
  })
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('without the order token it shows nothing and calls nothing', async () => {
    const fetchMock = vi.fn<typeof fetch>()
    vi.stubGlobal('fetch', fetchMock)

    const { wrapper } = await mountAt(OrderPage, `/orders/${ID}/return`, { order: ID })
    await flushPromises()

    expect(wrapper.find('[data-test="order-not-found"]').exists()).toBe(true)
    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('treats the return page as pending until the server reports paid, then shows tickets', async () => {
    sessionStorage.setItem(`ticketos.order.${ID}`, 'tok')
    const responses = [
      order(),
      order(),
      order({ status: 'paid', paid_at: '2027-01-01T00:01:00+00:00', payment: { id: 'pay', status: 'paid', checkout_url: null, attempt: 1 },
        tickets: [{ id: 't1', ticket_number: 'AAAA-BBBB-CCCC', ticket_type: 'Day ticket', status: 'active', qr_token: 'T1.secret' }],
        tickets_pdf_url: '/api/v1/storefront/orders/x/tickets.pdf?signature=s' }),
    ]
    const fetchMock = vi.fn(async (_url: string, init?: RequestInit) => {
      expect((init!.headers as Record<string, string>)['X-Order-Token']).toBe('tok')
      return json(responses.shift())
    })
    vi.stubGlobal('fetch', fetchMock)

    const { wrapper } = await mountAt(OrderPage, `/orders/${ID}/return`, { order: ID })
    await flushPromises()
    expect(wrapper.find('[data-test="status-pending_payment"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="tickets"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="pay-now"]').attributes('href')).toBe('http://psp.test/checkout/1')

    await vi.advanceTimersByTimeAsync(3_000)
    await flushPromises()
    expect(wrapper.find('[data-test="status-pending_payment"]').exists()).toBe(true)

    await vi.advanceTimersByTimeAsync(3_000)
    await flushPromises()
    expect(wrapper.find('[data-test="status-paid"]').exists()).toBe(true)
    expect(wrapper.find('[data-test="tickets"]').text()).toContain('AAAA-BBBB-CCCC')
    expect(wrapper.find('[data-test="pdf"]').exists()).toBe(true)
    expect(wrapper.html()).not.toContain('T1.secret')

    // Final status: polling stops.
    await vi.advanceTimersByTimeAsync(60_000)
    expect(fetchMock).toHaveBeenCalledTimes(3)
  })

  it('offers a new payment attempt after a failed payment', async () => {
    sessionStorage.setItem(`ticketos.order.${ID}`, 'tok')
    const assign = vi.fn()
    vi.stubGlobal('location', { ...window.location, assign })
    document.cookie = 'XSRF-TOKEN=test-token'
    const calls: string[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      calls.push(`${init?.method ?? 'GET'} ${url}`)
      if (init?.method === 'POST') return json(order({ payment: { id: 'pay2', status: 'open', checkout_url: 'http://psp.test/checkout/2', attempt: 2 } }), 201)
      return json(order({ payment: { id: 'pay', status: 'failed', checkout_url: null, attempt: 1 } }))
    }))

    const { wrapper } = await mountAt(OrderPage, `/orders/${ID}`, { order: ID })
    await flushPromises()
    expect(wrapper.find('[data-test="payment-failed"]').exists()).toBe(true)

    await wrapper.find('[data-test="pay-again"]').trigger('click')
    await flushPromises()

    expect(calls).toContain(`POST /api/v1/storefront/orders/${ID}/payments`)
    expect(assign).toHaveBeenCalledWith('http://psp.test/checkout/2')
  })
})
