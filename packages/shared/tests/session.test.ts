import { describe, expect, it, vi } from 'vitest'
import { ApiError } from '../src/api/errors'
import type { AuthApi } from '../src/api/auth'
import type { MeData } from '../src/api/types'
import { createSession } from '../src/composables/session'

const me: MeData = {
  user: { id: 'u1', type: 'user', attributes: { name: 'Owner A', email: 'owner.a@example.test', email_verified: true, locale: 'nl', phone: null, status: 'active', mfa_enabled: false, created_at: null } },
  memberships: [{ id: 'm1', kind: 'staff', status: 'active', organization: { id: 'org-a', name: 'A', slug: 'a', status: 'active', require_mfa: false }, permissions: ['members.view'] }],
  platform_permissions: [],
  support_sessions: [],
}

function api(overrides: Partial<AuthApi> = {}): AuthApi {
  return {
    me: vi.fn().mockResolvedValue(me),
    login: vi.fn().mockResolvedValue(me.user),
    logout: vi.fn().mockResolvedValue(undefined),
    register: vi.fn(),
    forgotPassword: vi.fn(),
    resetPassword: vi.fn(),
    resendVerification: vi.fn(),
    ...overrides,
  }
}

describe('createSession', () => {
  it('treats 401 as signed out and caches the result', async () => {
    const auth = api({ me: vi.fn().mockRejectedValue(new ApiError('unauthenticated', 'x', 401, null)) })
    const session = createSession(auth)

    expect(await session.load()).toBeNull()
    expect(await session.load()).toBeNull()
    expect(auth.me).toHaveBeenCalledTimes(1)
    expect(session.isAuthenticated.value).toBe(false)
  })

  it('rethrows unexpected errors instead of signing the user out silently', async () => {
    const session = createSession(api({ me: vi.fn().mockRejectedValue(new ApiError('internal_error', 'x', 500, null)) }))

    await expect(session.load()).rejects.toMatchObject({ code: 'internal_error' })
  })

  it('exposes server-resolved permissions per organization only', async () => {
    const session = createSession(api())
    await session.load()

    expect(session.can('org-a', 'members.view')).toBe(true)
    expect(session.can('org-a', 'members.manage')).toBe(false)
    expect(session.can('org-b', 'members.view')).toBe(false)
    expect(session.canPlatform('platform.support.read')).toBe(false)
  })

  it('clears the user on logout even if the request fails', async () => {
    const session = createSession(api({ logout: vi.fn().mockRejectedValue(new ApiError('network_error', 'x', 0, null)) }))
    await session.load()

    await expect(session.logout()).rejects.toBeInstanceOf(ApiError)
    expect(session.me.value).toBeNull()
  })
})
