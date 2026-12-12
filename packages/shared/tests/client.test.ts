import { describe, expect, it, vi } from 'vitest'
import { ApiClient } from '../src/api/client'
import { ApiError } from '../src/api/errors'

function jsonResponse(body: unknown, status = 200, headers: Record<string, string> = {}): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json', ...headers },
  })
}

function client(fetchImpl: typeof fetch) {
  return new ApiClient({
    baseUrl: '/api/v1',
    locale: () => 'fr',
    fetchImpl,
    generateCorrelationId: () => 'client-correlation-1',
  })
}

describe('ApiClient', () => {
  it('sends correlation id, locale and JSON headers and returns the envelope', async () => {
    const fetchImpl = vi.fn<typeof fetch>().mockResolvedValue(
      jsonResponse({ data: { status: 'ok' }, meta: { correlation_id: 'client-correlation-1' } }),
    )

    const result = await client(fetchImpl).get<{ status: string }>('/health')

    expect(result.data.status).toBe('ok')
    const [url, init] = fetchImpl.mock.calls[0]!
    expect(url).toBe('/api/v1/health')
    const headers = init?.headers as Record<string, string>
    expect(headers['X-Correlation-ID']).toBe('client-correlation-1')
    expect(headers['Accept-Language']).toBe('fr')
    expect(headers.Accept).toBe('application/json')
    expect(init?.credentials).toBe('same-origin')
  })

  it('sends Idempotency-Key and JSON body for mutations', async () => {
    const fetchImpl = vi.fn<typeof fetch>().mockResolvedValue(jsonResponse({ data: {}, meta: {} }, 201))

    await client(fetchImpl).request('/orders', { method: 'POST', body: { a: 1 }, idempotencyKey: 'idem-1' })

    const init = fetchImpl.mock.calls[0]![1]!
    const headers = init.headers as Record<string, string>
    expect(headers['Idempotency-Key']).toBe('idem-1')
    expect(headers['Content-Type']).toBe('application/json')
    expect(init.body).toBe('{"a":1}')
  })

  it('maps the error envelope to ApiError', async () => {
    const fetchImpl = vi.fn<typeof fetch>().mockResolvedValue(
      jsonResponse({
        error: { code: 'inventory_unavailable', message: 'Not available', details: { available: 0 }, correlation_id: 'srv-1' },
      }, 409),
    )

    const error = await client(fetchImpl).get('/x').catch((e: unknown) => e)

    expect(error).toBeInstanceOf(ApiError)
    expect(error).toMatchObject({ code: 'inventory_unavailable', status: 409, correlationId: 'srv-1', details: { available: 0 } })
  })

  it('returns the data envelope of a 503 readiness response instead of throwing', async () => {
    const fetchImpl = vi.fn<typeof fetch>().mockResolvedValue(
      jsonResponse({ data: { status: 'fail', checks: {} }, meta: { correlation_id: 'x' } }, 503),
    )

    const result = await client(fetchImpl).get<{ status: string }>('/health/ready')

    expect(result.data.status).toBe('fail')
  })

  it('reports network failures as network_error with the client correlation id', async () => {
    const fetchImpl = vi.fn<typeof fetch>().mockRejectedValue(new TypeError('Failed to fetch'))

    await expect(client(fetchImpl).get('/x')).rejects.toMatchObject({
      code: 'network_error',
      status: 0,
      correlationId: 'client-correlation-1',
    })
  })

  it('reports non-JSON responses as invalid_response', async () => {
    const fetchImpl = vi.fn<typeof fetch>().mockResolvedValue(new Response('<html>502</html>', { status: 502 }))

    await expect(client(fetchImpl).get('/x')).rejects.toMatchObject({ code: 'invalid_response', status: 502 })
  })
})
