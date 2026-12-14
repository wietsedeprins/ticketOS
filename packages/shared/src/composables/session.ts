import { computed, readonly, ref } from 'vue'
import { ApiError } from '../api/errors'
import type { AuthApi } from '../api/auth'
import type { LoginPayload, MeData, MembershipSummary } from '../api/types'

/**
 * Reactive view of the signed-in user. The server stays authoritative for
 * permissions: these values only decide what the UI shows (CLAUDE.md §15).
 */
export function createSession(auth: AuthApi) {
  const me = ref<MeData | null>(null)
  const loaded = ref(false)
  let pending: Promise<MeData | null> | null = null

  async function load(force = false): Promise<MeData | null> {
    if (loaded.value && !force) return me.value
    pending ??= auth.me()
      .then((data) => {
        me.value = data
        return data
      })
      .catch((error: unknown) => {
        if (error instanceof ApiError && error.status === 401) {
          me.value = null
          return null
        }
        throw error
      })
      .finally(() => {
        loaded.value = true
        pending = null
      })

    return pending
  }

  async function login(payload: LoginPayload): Promise<MeData | null> {
    await auth.login(payload)
    return load(true)
  }

  async function logout(): Promise<void> {
    try {
      await auth.logout()
    } finally {
      me.value = null
    }
  }

  function membership(organizationId: string): MembershipSummary | undefined {
    return me.value?.memberships.find((m) => m.organization.id === organizationId)
  }

  function can(organizationId: string, permission: string): boolean {
    return membership(organizationId)?.permissions.includes(permission) ?? false
  }

  function canPlatform(permission: string): boolean {
    return me.value?.platform_permissions.includes(permission) ?? false
  }

  return {
    me: readonly(me),
    loaded: readonly(loaded),
    isAuthenticated: computed(() => me.value !== null),
    load,
    login,
    logout,
    membership,
    can,
    canPlatform,
  }
}

export type Session = ReturnType<typeof createSession>
