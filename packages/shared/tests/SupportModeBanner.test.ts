import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import SupportModeBanner from '../src/components/SupportModeBanner.vue'
import type { SupportSessionResource } from '../src/api/types'
import { createTicketosI18n } from '../src/i18n'

const NOW = Date.parse('2026-12-14T10:00:00Z')

function session(overrides: Partial<SupportSessionResource['attributes']> = {}): SupportSessionResource {
  return {
    id: 'sess-1',
    type: 'support_session',
    attributes: {
      organization: { id: 'org-1', name: 'Demo Festival A' },
      reason: 'Ticket #4711: invitations failing',
      access_level: 'read_only',
      status: 'active',
      started_at: '2026-12-14T09:50:00Z',
      expires_at: '2026-12-14T10:30:00Z',
      ended_at: null,
      ...overrides,
    },
  }
}

function mountBanner(s: SupportSessionResource, now: () => number = () => NOW) {
  return mount(SupportModeBanner, { props: { session: s, now }, global: { plugins: [createTicketosI18n('nl')] } })
}

describe('SupportModeBanner', () => {
  afterEach(() => vi.useRealTimers())

  it('always shows organization, access level, remaining time and reason', () => {
    const wrapper = mountBanner(session())

    expect(wrapper.attributes('role')).toBe('status')
    expect(wrapper.text()).toContain('Supportmodus')
    expect(wrapper.text()).toContain('Demo Festival A')
    expect(wrapper.find('[data-test="support-level"]').text()).toBe('alleen lezen')
    expect(wrapper.find('[data-test="support-remaining"]').text()).toBe('nog 30 min')
    expect(wrapper.text()).toContain('Ticket #4711')
  })

  it('emits end with the session id', async () => {
    const wrapper = mountBanner(session())

    await wrapper.find('[data-test="support-end"]').trigger('click')

    expect(wrapper.emitted('end')).toEqual([['sess-1']])
  })

  it('switches to the expired state and emits expired when time runs out', async () => {
    vi.useFakeTimers()
    let now = Date.parse('2026-12-14T10:29:50Z')
    const wrapper = mountBanner(session(), () => now)
    expect(wrapper.find('[data-test="support-end"]').exists()).toBe(true)

    now = Date.parse('2026-12-14T10:30:05Z')
    await vi.advanceTimersByTimeAsync(15000)

    expect(wrapper.emitted('expired')).toEqual([['sess-1']])
    expect(wrapper.find('[data-test="support-remaining"]').text()).toBe('sessie beëindigd')
    expect(wrapper.find('[data-test="support-end"]').exists()).toBe(false)
  })

  it('treats a server-ended session as expired', () => {
    const wrapper = mountBanner(session({ status: 'ended' }))

    expect(wrapper.find('[data-test="support-end"]').exists()).toBe(false)
  })
})
