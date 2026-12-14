import {
  ApiClient,
  createAuthApi,
  createSession,
  type ApiCredentialResource,
  type InvitationResource,
  type MembershipKind,
  type MembershipResource,
  type OrganizationResource,
  type PermissionCatalog,
  type RoleResource,
} from '@ticketos/shared'
import { i18n } from './i18n'

/**
 * Same-origin API client; the dev server and production Nginx proxy /api
 * and /sanctum. Authentication is the HttpOnly Sanctum session cookie.
 */
export const apiClient = new ApiClient({
  baseUrl: '/api/v1',
  locale: () => i18n.global.locale.value,
  csrfCookieUrl: '/sanctum/csrf-cookie',
})

export const authApi = createAuthApi(apiClient)
export const session = createSession(authApi)

const org = (id: string, path = '') => `/organizations/${encodeURIComponent(id)}${path}`

/** Organizer calls. Tenant context is derived server-side from the membership. */
export const organizerApi = {
  async createOrganization(payload: { name: string; slug: string; country_code: string; default_locale?: string }) {
    return (await apiClient.post<OrganizationResource>('/organizations', payload)).data
  },
  async organization(id: string) {
    return (await apiClient.get<OrganizationResource>(org(id))).data
  },
  async members(id: string) {
    return (await apiClient.get<MembershipResource[]>(org(id, '/members?page[limit]=100'))).data
  },
  async setMemberStatus(id: string, membershipId: string, status: 'active' | 'suspended') {
    return (await apiClient.patch<MembershipResource>(org(id, `/members/${encodeURIComponent(membershipId)}`), { status })).data
  },
  async revokeMember(id: string, membershipId: string) {
    return (await apiClient.delete<MembershipResource>(org(id, `/members/${encodeURIComponent(membershipId)}`))).data
  },
  async invitations(id: string) {
    return (await apiClient.get<InvitationResource[]>(org(id, '/invitations?page[limit]=100'))).data
  },
  async invite(id: string, payload: { email: string; kind: MembershipKind; role_ids: string[] }) {
    return (await apiClient.post<InvitationResource>(org(id, '/invitations'), payload)).data
  },
  async revokeInvitation(id: string, invitationId: string) {
    return (await apiClient.post<InvitationResource>(org(id, `/invitations/${encodeURIComponent(invitationId)}/revoke`))).data
  },
  async acceptInvitation(token: string) {
    return (await apiClient.post<MembershipResource & { organization: { id: string; name: string } }>('/invitations/accept', { token })).data
  },
  async roles(id: string) {
    return (await apiClient.get<RoleResource[]>(org(id, '/roles'))).data
  },
  async apiCredentials(id: string) {
    return (await apiClient.get<ApiCredentialResource[]>(org(id, '/api-credentials'))).data
  },
  async createApiCredential(id: string, payload: { name: string; scopes: string[] }) {
    return (await apiClient.post<ApiCredentialResource>(org(id, '/api-credentials'), payload)).data
  },
  async rotateApiCredential(id: string, credentialId: string) {
    return (await apiClient.post<ApiCredentialResource>(org(id, `/api-credentials/${encodeURIComponent(credentialId)}/rotate`))).data
  },
  async revokeApiCredential(id: string, credentialId: string) {
    return (await apiClient.post<ApiCredentialResource>(org(id, `/api-credentials/${encodeURIComponent(credentialId)}/revoke`))).data
  },
  async permissionCatalog() {
    return (await apiClient.get<PermissionCatalog>('/permissions')).data
  },
}
