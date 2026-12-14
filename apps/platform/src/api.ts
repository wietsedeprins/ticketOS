import {
  ApiClient,
  createAuthApi,
  createSession,
  type MembershipResource,
  type OrganizationResource,
  type SupportAccessLevel,
  type SupportSessionResource,
} from '@ticketos/shared'
import { ref } from 'vue'
import { i18n } from './i18n'

/** Same-origin API client using the HttpOnly Sanctum session cookie (ADR-0004). */
export const apiClient = new ApiClient({
  baseUrl: '/api/v1',
  locale: () => i18n.global.locale.value,
  csrfCookieUrl: '/sanctum/csrf-cookie',
})

export const authApi = createAuthApi(apiClient)
export const session = createSession(authApi)

const SUPPORT_HEADER = 'X-Support-Session'

export const platformApi = {
  async organizations() {
    return (await apiClient.get<OrganizationResource[]>('/platform/organizations?page[limit]=100')).data
  },
  async supportSessions(activeOnly = true) {
    return (await apiClient.get<SupportSessionResource[]>(`/platform/support-sessions${activeOnly ? '?filter[active]=1' : ''}`)).data
  },
  async startSupport(payload: { organization_id: string; reason: string; access_level: SupportAccessLevel; duration_minutes: number }) {
    return (await apiClient.post<SupportSessionResource>('/platform/support-sessions', payload)).data
  },
  async endSupport(id: string) {
    return (await apiClient.post<SupportSessionResource>(`/platform/support-sessions/${encodeURIComponent(id)}/end`)).data
  },
  /**
   * Organization reads inside a support session. The server checks that the
   * session is the operator's own, active and for this organization, and
   * audits every request.
   */
  supportScoped(sessionId: string, organizationId: string) {
    const headers = { [SUPPORT_HEADER]: sessionId }
    const base = `/organizations/${encodeURIComponent(organizationId)}`
    return {
      async organization() {
        return (await apiClient.get<OrganizationResource>(base, { headers })).data
      },
      async members() {
        return (await apiClient.get<MembershipResource[]>(`${base}/members?page[limit]=100`, { headers })).data
      },
    }
  },
}

/** Active support sessions of this operator; drives the global banner. */
export const supportSessions = ref<SupportSessionResource[]>([])

export async function refreshSupportSessions(): Promise<void> {
  supportSessions.value = session.canPlatform('platform.support.read') ? await platformApi.supportSessions() : []
}

export async function endSupportSession(id: string): Promise<void> {
  await platformApi.endSupport(id)
  await refreshSupportSessions()
}
