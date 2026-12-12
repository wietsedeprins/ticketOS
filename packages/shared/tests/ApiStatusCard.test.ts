import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import ApiStatusCard from '../src/components/ApiStatusCard.vue'
import { ApiClient } from '../src/api/client'
import { createTicketosI18n } from '../src/i18n'

function mountWith(fetchImpl: typeof fetch) {
  const client = new ApiClient({ baseUrl: '/api/v1', fetchImpl, generateCorrelationId: () => 'cid-1' })
  return mount(ApiStatusCard, {
    props: { client },
    global: { plugins: [createTicketosI18n('en')] },
  })
}

describe('ApiStatusCard', () => {
  it('shows loading, then the healthy state', async () => {
    const fetchImpl = vi.fn<typeof fetch>().mockResolvedValue(new Response(JSON.stringify({
      data: { status: 'ok', service: 'ticketos-api', api_version: 'v1', time: '2026-01-01T00:00:00Z' },
      meta: { correlation_id: 'cid-1' },
    }), { status: 200 }))

    const wrapper = mountWith(fetchImpl)
    expect(wrapper.find('[data-test="status-loading"]').exists()).toBe(true)

    await flushPromises()

    expect(wrapper.find('[data-test="status-ok"]').text()).toContain('API is operational')
    expect(wrapper.text()).toContain('API version v1')
  })

  it('shows an error with the correlation reference and can retry', async () => {
    const fetchImpl = vi.fn<typeof fetch>()
      .mockResolvedValueOnce(new Response(JSON.stringify({
        error: { code: 'internal_error', message: 'x', details: {}, correlation_id: 'srv-42' },
      }), { status: 500 }))
      .mockRejectedValueOnce(new TypeError('offline'))

    const wrapper = mountWith(fetchImpl)
    await flushPromises()

    expect(wrapper.find('[data-test="status-error"]').text()).toContain('Reference: srv-42')

    await wrapper.find('button').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-test="status-error"]').text()).toContain('not reachable')
    expect(fetchImpl).toHaveBeenCalledTimes(2)
  })
})
