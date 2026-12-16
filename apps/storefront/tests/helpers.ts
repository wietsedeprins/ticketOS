import { mount } from '@vue/test-utils'
import type { Component } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '../src/i18n'
import { routes } from '../src/router'

export function json(data: unknown, status = 200, meta: Record<string, unknown> = {}) {
  return new Response(JSON.stringify({ data, meta: { correlation_id: 'c', ...meta } }), { status })
}

export function errorJson(code: string, status: number, message = code) {
  return new Response(JSON.stringify({ error: { code, message, details: {}, correlation_id: 'c' } }), { status })
}

export async function mountAt(component: Component, path: string, props: Record<string, unknown> = {}) {
  const router = createRouter({ history: createMemoryHistory(), routes })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(component, { props, global: { plugins: [i18n, router] } })
  return { wrapper, router }
}

export const event = (overrides: Record<string, unknown> = {}) => ({
  id: '01event00000000000000000000',
  type: 'storefront_event',
  attributes: {
    slug: 'summer', organization: { slug: 'org-a', name: 'Org A' }, name: 'Summer Fest', description: 'Synthetic', terms: null, status: 'published',
    starts_at: '2027-07-01T12:00:00+00:00', ends_at: '2027-07-01T22:00:00+00:00', doors_open_at: null, timezone: 'Europe/Brussels', currency: 'EUR',
    max_tickets_per_order: 6, venue: { name: 'Demo Arena', city: 'Brussel', country_code: 'BE' }, ...overrides,
  },
})

export const order = (attributes: Record<string, unknown> = {}) => ({
  id: '01order00000000000000000000',
  type: 'order',
  attributes: {
    order_number: 'TO-ABC12345', status: 'pending_payment', currency: 'EUR', subtotal_minor: 5000, discount_minor: 0, service_fee_minor: 300, tax_minor: 335,
    total_minor: 5300, refunded_minor: 0, is_free: false, locale: 'en', expires_at: '2027-01-01T00:15:00+00:00', paid_at: null,
    buyer: { first_name: 'Test', last_name: 'Buyer' },
    event: { id: '01event00000000000000000000', slug: 'summer', name: 'Summer Fest', starts_at: '2027-07-01T12:00:00+00:00', timezone: 'Europe/Brussels' },
    items: [{ description: 'Day ticket', quantity: 2, unit_price_minor: 2500, discount_minor: 0, service_fee_minor: 300, tax_minor: 335, line_total_minor: 5300 }],
    payment: { id: 'pay', status: 'open', checkout_url: 'http://psp.test/checkout/1', attempt: 1 },
    tickets: [], tickets_pdf_url: null, ...attributes,
  },
})
