import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import EventPage from '../src/pages/EventPage.vue'
import EventsPanel from '../src/components/EventsPanel.vue'
import { session } from '../src/api'
import { i18n } from '../src/i18n'
import { routes } from '../src/router'

function json(data: unknown, status = 200) {
  return new Response(JSON.stringify({ data, meta: { correlation_id: 'c' } }), { status })
}

const me = (permissions: string[]) => ({
  user: { id: 'u', type: 'user', attributes: {} },
  memberships: [{ id: 'm', kind: 'staff', status: 'active', organization: { id: 'org-a' }, permissions }],
  platform_permissions: [],
  support_sessions: [],
})

const event = (status = 'draft') => ({
  id: 'ev-1',
  type: 'event',
  attributes: {
    name: 'Synthetic Fest', slug: 'synthetic-fest', description: null, status, visibility: 'public',
    starts_at: '2027-07-10T16:00:00+00:00', ends_at: '2027-07-11T21:00:00+00:00', doors_open_at: null,
    timezone: 'Europe/Brussels', currency: 'EUR', capacity: null, max_tickets_per_order: 20,
    sales_starts_at: null, sales_ends_at: null, publish_at: null, published_at: null, cancelled_at: null, venue: null, translations: {},
  },
})

const availability = {
  event_id: 'ev-1', status: 'draft', currency: 'EUR',
  ticket_types: [{ ticket_type_id: 'tt-1', code: 'GA', name: 'General', status: 'active', total: 10, reserved: 3, sold: 2, available: 5, current_price_minor: 4950, currency: 'EUR', on_sale: false }],
}

function mountWithRouter(component: object, props: Record<string, string>) {
  const router = createRouter({ history: createMemoryHistory(), routes })
  return mount(component, { props, global: { plugins: [i18n, router] } })
}

describe('EventPage', () => {
  beforeEach(() => {
    i18n.global.locale.value = 'en'
    document.cookie = 'XSRF-TOKEN=test-token'
  })
  afterEach(() => vi.unstubAllGlobals())

  it('shows server stock and publishes through the API', async () => {
    const calls: string[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      calls.push(`${init?.method ?? 'GET'} ${url}`)
      if (url === '/api/v1/me') return json(me(['events.view', 'events.manage']))
      if (url.endsWith('/availability')) return json(availability)
      if (url.endsWith('/publish')) return json(event('published'))
      return json(event())
    }))
    await session.load(true)

    const wrapper = mountWithRouter(EventPage, { id: 'org-a', eventId: 'ev-1' })
    await flushPromises()

    expect(wrapper.find('[data-test="ticket-type-available"]').text()).toBe('5')
    expect(wrapper.text()).toContain('€49.50')
    await wrapper.find('[data-test="event-action-publish"]').trigger('click')
    await flushPromises()

    expect(calls).toContain('POST /api/v1/organizations/org-a/events/ev-1/publish')
    expect(wrapper.find('[data-test="event-status"]').text()).toContain('On sale')
    expect(wrapper.find('[data-test="event-action-pause"]').exists()).toBe(true)
  })

  it('sends prices as integer minor units and rejects malformed amounts', async () => {
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url === '/api/v1/me') return json(me(['events.view', 'events.manage']))
      if (url.endsWith('/availability')) return json(availability)
      if (init?.method === 'POST' && url.endsWith('/ticket-types')) {
        bodies.push(JSON.parse(String(init.body)))
        return json({ id: 'tt-2' }, 201)
      }
      return json(event())
    }))
    await session.load(true)
    const wrapper = mountWithRouter(EventPage, { id: 'org-a', eventId: 'ev-1' })
    await flushPromises()

    await wrapper.find('input[name="code"]').setValue('VIP')
    await wrapper.find('input[name="ticket-name"]').setValue('VIP')
    await wrapper.find('input[name="price"]').setValue('12.345')
    await wrapper.find('[data-test="ticket-type-form"]').trigger('submit')
    await flushPromises()
    expect(bodies).toHaveLength(0)
    expect(wrapper.find('[role="alert"]').exists()).toBe(true)

    await wrapper.find('input[name="price"]').setValue('0,29')
    await wrapper.find('[data-test="ticket-type-form"]').trigger('submit')
    await flushPromises()
    expect(bodies).toEqual([expect.objectContaining({ code: 'VIP', price_minor: 29, status: 'active' })])
  })

  it('hides management for viewers', async () => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (url === '/api/v1/me') return json(me(['events.view']))
      if (url.endsWith('/availability')) return json(availability)
      return json(event('published'))
    }))
    await session.load(true)
    const wrapper = mountWithRouter(EventPage, { id: 'org-a', eventId: 'ev-1' })
    await flushPromises()

    expect(wrapper.find('[data-test="ticket-type-form"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="event-action-cancel"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-test="ticket-type-row"]')).toHaveLength(1)
  })
})

describe('EventsPanel', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('lists events in their own timezone and creates with local times', async () => {
    i18n.global.locale.value = 'en'
    const bodies: unknown[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url === '/api/v1/me') return json(me(['events.view', 'events.manage']))
      if (init?.method === 'POST') {
        bodies.push(JSON.parse(String(init.body)))
        return json(event(), 201)
      }
      return json([event()])
    }))
    await session.load(true)
    const wrapper = mountWithRouter(EventsPanel, { organizationId: 'org-a' })
    await flushPromises()

    expect(wrapper.findAll('[data-test="event-row"]')).toHaveLength(1)
    expect(wrapper.text()).toContain('6:00')

    await wrapper.find('input[name="name"]').setValue('Night')
    await wrapper.find('input[name="starts_at"]').setValue('2027-07-10T18:00')
    await wrapper.find('input[name="ends_at"]').setValue('2027-07-10T23:00')
    await wrapper.find('[data-test="event-form"]').trigger('submit')
    await flushPromises()

    expect(bodies).toEqual([{ name: 'Night', starts_at: '2027-07-10T18:00', ends_at: '2027-07-10T23:00', timezone: 'Europe/Brussels', capacity: null }])
  })
})
