import { describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { createSession, type AuthApi } from '@ticketos/shared'
import { ApiError } from '@ticketos/shared'
import { installAuthGuard, routes, safeRedirect } from '../src/router'

function signedOutSession() {
  const auth = { me: vi.fn().mockRejectedValue(new ApiError('unauthenticated', 'x', 401, null)) } as unknown as AuthApi
  return createSession(auth)
}

describe('organizer router', () => {
  it('sends signed-out visitors to login and keeps the target for afterwards', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes })
    installAuthGuard(router, signedOutSession())

    await router.push('/invitations/accept?token=abc')

    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.redirect).toBe('/invitations/accept?token=abc')
  })

  it('leaves public pages reachable without a session', async () => {
    const router = createRouter({ history: createMemoryHistory(), routes })
    installAuthGuard(router, signedOutSession())

    await router.push('/reset-password?token=t')

    expect(router.currentRoute.value.name).toBe('reset-password')
  })

  it('only follows same-origin relative redirects', () => {
    expect(safeRedirect('/organizations/x')).toBe('/organizations/x')
    expect(safeRedirect('//evil.example')).toBe('/')
    expect(safeRedirect('https://evil.example')).toBe('/')
    expect(safeRedirect(['/a'])).toBe('/')
  })
})
