import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import OrdersPanel from '../src/components/OrdersPanel.vue'
import { session } from '../src/api'
import { i18n } from '../src/i18n'

function json(data: unknown, status = 200) {
  return new Response(JSON.stringify({ data, meta: { correlation_id: 'c' } }), { status })
}

const summary = {
  order_number: 'TO-AAAA1111', status: 'paid', event_id: 'e1', event_name: 'Summer Fest', sales_channel: 'organizer_store',
  customer: { id: 'c1', email: 'buyer@example.test', first_name: 'Test', last_name: 'Buyer' }, currency: 'EUR',
  subtotal_minor: 5000, discount_minor: 0, service_fee_minor: 0, tax_minor: 283, total_minor: 5000, refunded_minor: 0, is_free: false,
  expires_at: '2027-01-01T00:15:00+00:00', paid_at: '2027-01-01T00:05:00+00:00', cancelled_at: null, created_at: '2027-01-01T00:00:00+00:00',
}
const detail = {
  id: 'o1', type: 'order',
  attributes: {
    ...summary,
    items: [{ description: 'Day ticket', category: 'day', quantity: 2, unit_price_minor: 2500, discount_minor: 0, service_fee_minor: 0, tax_rate_bp: 600, service_fee_tax_rate_bp: 2100, tax_minor: 283, line_total_minor: 5000 }],
    payments: [{ id: 'p1', attempt: 1, provider: 'sandbox', settlement_model: 'platform', status: 'paid', amount_minor: 5000, refunded_minor: 0, failure_code: null, paid_at: null, created_at: null }],
    refunds: [], tickets: [{ id: 't1', ticket_number: 'AAAA-BBBB-CCCC', ticket_type: 'Day ticket', status: 'active', issued_at: '2027-01-01T00:05:00+00:00', refunded_at: null }],
    history: [],
  },
}

function me(permissions: string[]) {
  return json({ user: { id: 'u', type: 'user', attributes: {} }, memberships: [{ id: 'm', kind: 'staff', status: 'active', organization: { id: 'org-a' }, permissions }], platform_permissions: [], support_sessions: [] })
}

describe('OrdersPanel', () => {
  beforeEach(() => {
    i18n.global.locale.value = 'en'
    document.cookie = 'XSRF-TOKEN=test-token'
    vi.stubGlobal('confirm', vi.fn(() => true))
  })
  afterEach(() => vi.unstubAllGlobals())

  it('lists orders and requests a full refund with an idempotency key', async () => {
    const requests: { method: string; url: string; init?: RequestInit }[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      requests.push({ method: init?.method ?? 'GET', url, init })
      if (url === '/api/v1/me') return me(['orders.view', 'orders.manage', 'finance.manage'])
      if (url.includes('/refunds')) return json({ id: 'r1', type: 'refund', attributes: { kind: 'order', status: 'requested', amount_minor: 5000, currency: 'EUR', reason: null, failure_code: null, completed_at: null, created_at: null } }, 201)
      if (url.endsWith('/orders/o1')) return json(detail)
      return json([{ id: 'o1', type: 'order', attributes: summary }])
    }))
    await session.load(true)

    const wrapper = mount(OrdersPanel, { props: { organizationId: 'org-a' }, global: { plugins: [i18n] } })
    await flushPromises()
    expect(wrapper.findAll('[data-test="order-row"]')).toHaveLength(1)

    await wrapper.find('[data-test="order-row"] button').trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-test="order-detail"]').text()).toContain('AAAA-BBBB-CCCC')

    await wrapper.find('[data-test="refund-full"]').trigger('click')
    await flushPromises()

    const refund = requests.find((r) => r.method === 'POST' && r.url === '/api/v1/organizations/org-a/orders/o1/refunds')!
    expect((refund.init!.headers as Record<string, string>)['Idempotency-Key']).toMatch(/^[0-9a-f-]{36}$/)
    expect(JSON.parse(String(refund.init!.body))).toEqual({})
    expect(wrapper.find('[data-test="notice"]').exists()).toBe(true)
  })

  it('validates a partial amount client-side before calling the server', async () => {
    const fetchMock = vi.fn(async (url: string) => {
      if (url === '/api/v1/me') return me(['orders.view', 'finance.manage'])
      if (url.endsWith('/orders/o1')) return json(detail)
      return json([{ id: 'o1', type: 'order', attributes: summary }])
    })
    vi.stubGlobal('fetch', fetchMock)
    await session.load(true)
    const wrapper = mount(OrdersPanel, { props: { organizationId: 'org-a' }, global: { plugins: [i18n] } })
    await flushPromises()
    await wrapper.find('[data-test="order-row"] button').trigger('click')
    await flushPromises()

    await wrapper.find('[data-test="refund-amount"]').setValue('12,345')
    await wrapper.find('[data-test="refund-partial"]').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain(i18n.global.t('orders.invalidAmount'))
    expect(fetchMock.mock.calls.some(([url]) => String(url).includes('/refunds'))).toBe(false)
    // Without orders.manage there is no cancel button.
    expect(wrapper.find('[data-test="cancel-order"]').exists()).toBe(false)
  })

  it('hides refund actions without finance.manage', async () => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (url === '/api/v1/me') return me(['orders.view', 'orders.manage'])
      if (url.endsWith('/orders/o1')) return json(detail)
      return json([{ id: 'o1', type: 'order', attributes: summary }])
    }))
    await session.load(true)
    const wrapper = mount(OrdersPanel, { props: { organizationId: 'org-a' }, global: { plugins: [i18n] } })
    await flushPromises()
    await wrapper.find('[data-test="order-row"] button').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="refund-actions"]').exists()).toBe(false)
    // A paid order cannot be cancelled without finance.manage either.
    expect(wrapper.find('[data-test="cancel-order"]').exists()).toBe(false)
  })
})
