import type { ApiClient } from './client'
import type { LoginPayload, MeData, UserResource } from './types'

/**
 * First-party authentication calls (ADR-0004). The web apps use the
 * HttpOnly Sanctum session cookie; mobile token endpoints are not used here.
 */
export function createAuthApi(client: ApiClient) {
  return {
    async me(): Promise<MeData> {
      return (await client.get<MeData>('/me')).data
    },
    async login(payload: LoginPayload): Promise<UserResource> {
      // Always start from a fresh CSRF token: login regenerates the session.
      await client.refreshCsrfCookie()
      return (await client.post<UserResource>('/auth/login', payload)).data
    },
    async logout(): Promise<void> {
      await client.post('/auth/logout')
    },
    async register(payload: { name: string; email: string; password: string; password_confirmation: string; locale?: string }): Promise<UserResource> {
      await client.refreshCsrfCookie()
      return (await client.post<UserResource>('/auth/register', payload)).data
    },
    async forgotPassword(email: string): Promise<void> {
      await client.post('/auth/forgot-password', { email })
    },
    async resetPassword(payload: { token: string; email: string; password: string; password_confirmation: string }): Promise<void> {
      await client.post('/auth/reset-password', payload)
    },
    async resendVerification(): Promise<void> {
      await client.post('/auth/email/verification-notification')
    },
  }
}

export type AuthApi = ReturnType<typeof createAuthApi>
