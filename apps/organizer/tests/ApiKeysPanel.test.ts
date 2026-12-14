import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import ApiKeysPanel from '../src/components/ApiKeysPanel.vue'
import { session } from '../src/api'
import { i18n } from '../src/i18n'

const KEY = 'tkos_live_abcdefghijkl_' + 'x'.repeat(48)

function json(data: unknown, status = 200) {
  return new Response(JSON.stringify({ data, meta: { correlation_id: 'c' } }), { status })
}

const credential = (key?: string) => ({
  id: 'cred-1',
  type: 'api_credential',
  attributes: { name: 'Box office', key_prefix: 'abcdefghijkl', scopes: ['organization:read'], status: 'active', rate_limit_per_minute: null, last_used_at: null, expires_at: null, revoked_at: null, created_at: null, ...(key ? { key } : {}) },
})

describe('ApiKeysPanel', () => {
  beforeEach(() => {
    i18n.global.locale.value = 'en'
    document.cookie = 'XSRF-TOKEN=test-token'
  })
  afterEach(() => vi.unstubAllGlobals())

  it('shows a new key once and forgets it after dismissal', async () => {
    const calls: string[] = []
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      calls.push(`${init?.method ?? 'GET'} ${url}`)
      if (url === '/api/v1/me') {
        return json({ user: { id: 'u', type: 'user', attributes: {} }, memberships: [{ id: 'm', kind: 'staff', status: 'active', organization: { id: 'org-a' }, permissions: ['api_credentials.view', 'api_credentials.manage'] }], platform_permissions: [], support_sessions: [] })
      }
      if (url === '/api/v1/permissions') return json({ permissions: [], api_scopes: ['organization:read', 'events:read'] })
      if (init?.method === 'POST') return json(credential(KEY), 201)
      return json([credential()])
    }))
    await session.load(true)

    const wrapper = mount(ApiKeysPanel, { props: { organizationId: 'org-a' }, global: { plugins: [i18n] } })
    await flushPromises()
    expect(wrapper.findAll('[data-test="api-key-row"]')).toHaveLength(1)
    expect(wrapper.text()).not.toContain(KEY)

    await wrapper.find('input:not([type="checkbox"])').setValue('Box office')
    await wrapper.find('input[value="organization:read"]').setValue(true)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(calls).toContain('POST /api/v1/organizations/org-a/api-credentials')
    expect(wrapper.find('[data-test="api-key-value"]').text()).toBe(KEY)

    await wrapper.find('[data-test="api-key-dismiss"]').trigger('click')
    expect(wrapper.find('[data-test="api-key-reveal"]').exists()).toBe(false)
    expect(wrapper.html()).not.toContain(KEY)
  })

  it('hides management actions without the manage permission', async () => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (url === '/api/v1/me') {
        return json({ user: { id: 'u', type: 'user', attributes: {} }, memberships: [{ id: 'm', kind: 'staff', status: 'active', organization: { id: 'org-a' }, permissions: ['api_credentials.view'] }], platform_permissions: [], support_sessions: [] })
      }
      return json([credential()])
    }))
    await session.load(true)

    const wrapper = mount(ApiKeysPanel, { props: { organizationId: 'org-a' }, global: { plugins: [i18n] } })
    await flushPromises()

    expect(wrapper.find('form').exists()).toBe(false)
    expect(wrapper.text()).not.toContain(i18n.global.t('apiKeys.revoke'))
  })
})
