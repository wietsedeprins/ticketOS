import { describe, expect, it, vi } from 'vitest'
import { ApiClient } from '../src/api/client'

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })
}

/** Simulates the browser cookie jar: the csrf endpoint sets XSRF-TOKEN. */
function setup(initialToken: string | null = null) {
  let token = initialToken
  let issued = 0
  const fetchImpl = vi.fn<typeof fetch>(async (input) => {
    if (String(input) === '/sanctum/csrf-cookie') {
      issued += 1
      token = `token-${issued}`
      return new Response(null, { status: 204 })
    }
    return json({ data: { ok: true }, meta: { correlation_id: 'c' } })
  })
  const client = new ApiClient({
    baseUrl: '/api/v1',
    fetchImpl,
    csrfCookieUrl: '/sanctum/csrf-cookie',
    readCookie: (name) => (name === 'XSRF-TOKEN' ? token : null),
    generateCorrelationId: () => 'cid',
  })
  return { client, fetchImpl, setToken: (value: string | null) => { token = value } }
}

const headersOf = (call: Parameters<typeof fetch>) => call[1]?.headers as Record<string, string>

describe('ApiClient CSRF handshake', () => {
  it('fetches the CSRF cookie before the first mutation and echoes it', async () => {
    const { client, fetchImpl } = setup()

    await client.post('/auth/logout')

    expect(fetchImpl.mock.calls.map((c) => String(c[0]))).toEqual(['/sanctum/csrf-cookie', '/api/v1/auth/logout'])
    expect(headersOf(fetchImpl.mock.calls[1]!)['X-XSRF-TOKEN']).toBe('token-1')
  })

  it('does not touch CSRF for reads and reuses an existing cookie', async () => {
    const { client, fetchImpl } = setup('existing')

    await client.get('/me')
    await client.patch('/me', { name: 'x' })

    expect(fetchImpl).toHaveBeenCalledTimes(2)
    expect(headersOf(fetchImpl.mock.calls[0]!)['X-XSRF-TOKEN']).toBeUndefined()
    expect(headersOf(fetchImpl.mock.calls[1]!)['X-XSRF-TOKEN']).toBe('existing')
  })

  it('refreshes the token once and retries after a 419 mismatch', async () => {
    const { client, fetchImpl } = setup('stale')
    fetchImpl.mockImplementationOnce(async () => json({ error: { code: 'csrf_token_mismatch', message: 'expired', details: {}, correlation_id: 'c' } }, 419))

    const result = await client.post<{ ok: boolean }>('/organizations', { name: 'x' })

    expect(result.data.ok).toBe(true)
    expect(fetchImpl.mock.calls.map((c) => String(c[0]))).toEqual(['/api/v1/organizations', '/sanctum/csrf-cookie', '/api/v1/organizations'])
    expect(headersOf(fetchImpl.mock.calls[2]!)['X-XSRF-TOKEN']).toBe('token-1')
  })

  it('shares one CSRF request between concurrent mutations', async () => {
    const { client, fetchImpl } = setup()

    await Promise.all([client.post('/a'), client.post('/b')])

    expect(fetchImpl.mock.calls.filter((c) => String(c[0]) === '/sanctum/csrf-cookie')).toHaveLength(1)
  })

  it('merges per-request headers such as the support session id', async () => {
    const { client, fetchImpl } = setup('t')

    await client.get('/organizations/x', { headers: { 'X-Support-Session': 'sess-1' } })

    expect(headersOf(fetchImpl.mock.calls[0]!)['X-Support-Session']).toBe('sess-1')
  })
})
