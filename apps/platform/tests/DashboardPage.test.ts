import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import DashboardPage from '../src/pages/DashboardPage.vue'
import { session } from '../src/api'
import { i18n } from '../src/i18n'
import { routes } from '../src/router'

function json(data: unknown) {
  return new Response(JSON.stringify({ data, meta: { correlation_id: 'c' } }), { status: 200 })
}

describe('platform DashboardPage', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('blocks platform work until the operator has MFA', async () => {
    const fetchMock = vi.fn(async () => json({ user: { id: 'op', type: 'user', attributes: { mfa_enabled: false } }, memberships: [], platform_permissions: ['platform.support.read'], support_sessions: [] }))
    vi.stubGlobal('fetch', fetchMock)
    await session.load(true)

    const router = createRouter({ history: createMemoryHistory(), routes })
    const wrapper = mount(DashboardPage, { global: { plugins: [i18n, router] } })
    await flushPromises()

    expect(wrapper.find('[data-test="mfa-required"]').exists()).toBe(true)
    expect(fetchMock).toHaveBeenCalledTimes(1)
  })
})
