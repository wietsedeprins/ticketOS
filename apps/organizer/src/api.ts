import {
  ApiClient,
  createAuthApi,
  createSession,
  type ApiCredentialResource,
  type EventAvailability,
  type EventResource,
  type EventStatus,
  type InvitationResource,
  type MembershipKind,
  type MembershipResource,
  type OrderDetail,
  type OrderResource,
  type OrderStatus,
  type OrganizationResource,
  type PermissionCatalog,
  type RefundResource,
  type RoleResource,
  type TicketTypeResource,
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
  async events(id: string) {
    return (await apiClient.get<EventResource[]>(org(id, '/events?page[limit]=100'))).data
  },
  /** Times without offset are interpreted server-side in the event's timezone. */
  async createEvent(id: string, payload: { name: string; starts_at: string; ends_at: string; timezone: string; capacity?: number | null }) {
    return (await apiClient.post<EventResource>(org(id, '/events'), payload)).data
  },
  async event(id: string, eventId: string) {
    return (await apiClient.get<EventResource>(org(id, `/events/${encodeURIComponent(eventId)}`))).data
  },
  async publishEvent(id: string, eventId: string) {
    return (await apiClient.post<EventResource>(org(id, `/events/${encodeURIComponent(eventId)}/publish`))).data
  },
  async setEventStatus(id: string, eventId: string, status: Exclude<EventStatus, 'scheduled' | 'draft'>) {
    return (await apiClient.post<EventResource>(org(id, `/events/${encodeURIComponent(eventId)}/status`), { status })).data
  },
  async ticketTypes(id: string, eventId: string) {
    return (await apiClient.get<TicketTypeResource[]>(org(id, `/events/${encodeURIComponent(eventId)}/ticket-types`))).data
  },
  async createTicketType(id: string, eventId: string, payload: { code: string; name: string; category: string; price_minor: number; capacity: number; status: 'draft' | 'active' }) {
    return (await apiClient.post<TicketTypeResource>(org(id, `/events/${encodeURIComponent(eventId)}/ticket-types`), payload)).data
  },
  async availability(id: string, eventId: string) {
    return (await apiClient.get<EventAvailability>(org(id, `/events/${encodeURIComponent(eventId)}/availability`))).data
  },
  async permissionCatalog() {
    return (await apiClient.get<PermissionCatalog>('/permissions')).data
  },
}

/** Orders & refunds (Sprint 3). Every action is authorised again server-side. */
export const ordersApi = {
  async list(id: string, status?: OrderStatus) {
    const query = status ? `&status=${status}` : ''
    return (await apiClient.get<OrderResource[]>(org(id, `/orders?page[limit]=50${query}`))).data
  },
  async show(id: string, orderId: string) {
    return (await apiClient.get<OrderDetail>(org(id, `/orders/${encodeURIComponent(orderId)}`))).data
  },
  /** amountMinor null = full refund of the remaining balance. */
  async refund(id: string, orderId: string, amountMinor: number | null, reason: string | null, idempotencyKey: string) {
    const body: Record<string, unknown> = {}
    if (amountMinor !== null) body.amount_minor = amountMinor
    if (reason) body.reason = reason
    return (await apiClient.post<RefundResource>(org(id, `/orders/${encodeURIComponent(orderId)}/refunds`), body, { idempotencyKey })).data
  },
  async cancel(id: string, orderId: string) {
    return (await apiClient.post<OrderDetail>(org(id, `/orders/${encodeURIComponent(orderId)}/cancel`), {})).data
  },
  async resend(id: string, orderId: string) {
    return (await apiClient.post<{ queued: boolean }>(org(id, `/orders/${encodeURIComponent(orderId)}/resend-confirmation`))).data
  },
  async retryRefund(id: string, refundId: string) {
    return (await apiClient.post<RefundResource>(org(id, `/refunds/${encodeURIComponent(refundId)}/retry`))).data
  },
}
