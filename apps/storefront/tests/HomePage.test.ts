import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import HomePage from '../src/pages/HomePage.vue'
import { i18n } from '../src/i18n'

describe('storefront HomePage', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('renders the localized title and the live API status', async () => {
    i18n.global.locale.value = 'nl'
    const fetchMock = vi.fn<typeof fetch>().mockResolvedValue(new Response(JSON.stringify({
      data: { status: 'ok', service: 'ticketos-api', api_version: 'v1', time: '2026-01-01T00:00:00Z' },
      meta: { correlation_id: 'c' },
    }), { status: 200 }))
    vi.stubGlobal('fetch', fetchMock)

    const wrapper = mount(HomePage, { global: { plugins: [i18n] } })
    await flushPromises()

    expect(wrapper.find('h1').text()).toBe(i18n.global.t('app.storefront'))
    expect(wrapper.find('[data-test="placeholder"]').text()).not.toBe('')
    expect(wrapper.find('[data-test="status-ok"]').exists()).toBe(true)
    expect(fetchMock.mock.calls[0]![0]).toBe('/api/v1/health')
  })
})
