import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import SupportOrganizationPage from '../src/pages/SupportOrganizationPage.vue'
import { session, supportSessions } from '../src/api'
import { i18n } from '../src/i18n'

function json(data: unknown, status = 200) {
  return new Response(JSON.stringify({ data, meta: { correlation_id: 'c' } }), { status })
}

describe('SupportOrganizationPage', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    supportSessions.value = []
  })

  it('sends the support session header on every organization request', async () => {
    const seen: { url: string; support: string | undefined }[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      const headers = (init?.headers ?? {}) as Record<string, string>
      seen.push({ url, support: headers['X-Support-Session'] })
      if (url === '/api/v1/me') return json({ user: { id: 'op', type: 'user', attributes: { mfa_enabled: true } }, memberships: [], platform_permissions: ['platform.support.read'], support_sessions: [] })
      if (url.startsWith('/api/v1/platform/support-sessions')) {
        return json([{ id: 'sess-1', type: 'support_session', attributes: { organization: { id: 'org-a', name: 'Demo Festival A' }, reason: 'Ticket #1 reason text', access_level: 'read_only', status: 'active', started_at: '2026-12-14T10:00:00Z', expires_at: '2099-01-01T00:00:00Z', ended_at: null } }])
      }
      if (url === '/api/v1/organizations/org-a') return json({ id: 'org-a', type: 'organization', attributes: { name: 'Demo Festival A', status: 'active' } })
      if (url.startsWith('/api/v1/organizations/org-a/members')) return json([{ id: 'm1', type: 'membership', attributes: { kind: 'staff', status: 'active', user: { name: 'Owner A' } } }])
      return json({}, 404)
    }))
    i18n.global.locale.value = 'en'
    await session.load(true)

    const wrapper = mount(SupportOrganizationPage, { props: { sessionId: 'sess-1' }, global: { plugins: [i18n] } })
    await flushPromises()

    const orgCalls = seen.filter((c) => c.url.startsWith('/api/v1/organizations/'))
    expect(orgCalls).toHaveLength(2)
    expect(orgCalls.every((c) => c.support === 'sess-1')).toBe(true)
    expect(seen.filter((c) => !c.url.startsWith('/api/v1/organizations/')).every((c) => c.support === undefined)).toBe(true)
    expect(wrapper.findAll('[data-test="support-member"]')).toHaveLength(1)
  })

  it('shows the server error when the session has expired', async () => {
    supportSessions.value = [{ id: 'sess-2', type: 'support_session', attributes: { organization: { id: 'org-a', name: 'A' }, reason: 'r', access_level: 'read_only', status: 'active', started_at: '', expires_at: '2099-01-01T00:00:00Z', ended_at: null } }]
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (url.startsWith('/api/v1/platform/support-sessions')) return json([])
      return new Response(JSON.stringify({ error: { code: 'support_session_expired', message: 'Support session has ended.', details: {}, correlation_id: 'r1' } }), { status: 403 })
    }))

    const wrapper = mount(SupportOrganizationPage, { props: { sessionId: 'sess-2' }, global: { plugins: [i18n] } })
    await flushPromises()

    expect(wrapper.find('[data-test="error-alert"]').text()).toContain('Support session has ended.')
  })
})
