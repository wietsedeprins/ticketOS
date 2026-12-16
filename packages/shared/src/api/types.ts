/**
 * Envelope types mirroring backend/openapi/v1.yaml. The backend is the
 * source of truth; keep these in sync with the OpenAPI contract.
 */
export interface ApiMeta {
  correlation_id: string | null
  [key: string]: unknown
}

export interface ApiSuccess<T> {
  data: T
  meta: ApiMeta
}

export interface ApiErrorBody {
  error: {
    code: string
    message: string
    details: Record<string, unknown>
    correlation_id: string | null
  }
}

export interface HealthStatus {
  status: 'ok'
  service: string
  api_version: string
  time: string
}

export type CheckStatus = 'ok' | 'fail'

export interface ReadinessStatus {
  status: 'ok' | 'degraded' | 'fail'
  checks: Record<string, { status: CheckStatus; critical: boolean; duration_ms: number }>
  time: string
}

/** JSON:API-style resource as returned by every TicketOS resource. */
export interface Resource<TType extends string, TAttributes> {
  id: string
  type: TType
  attributes: TAttributes
}

export interface PageMeta extends ApiMeta {
  page?: { limit: number; next_cursor: string | null }
}

export type UserStatus = 'active' | 'blocked'
export type OrganizationStatus = 'pending' | 'active' | 'suspended' | 'closed'
export type MembershipKind = 'staff' | 'partner' | 'external_seller'
export type MembershipStatus = 'active' | 'suspended' | 'revoked'
export type InvitationStatus = 'pending' | 'accepted' | 'revoked' | 'expired'
export type SupportAccessLevel = 'read_only' | 'read_write'

export type UserResource = Resource<'user', {
  name: string
  email: string
  email_verified: boolean
  locale: string
  phone: string | null
  status: UserStatus
  mfa_enabled: boolean
  created_at: string | null
}>

export interface MembershipSummary {
  id: string
  kind: MembershipKind
  status: MembershipStatus
  organization: { id: string; name: string; slug: string; status: OrganizationStatus; require_mfa: boolean }
  /** Effective permissions in this organization, resolved server-side. */
  permissions: string[]
}

export interface MeData {
  user: UserResource
  memberships: MembershipSummary[]
  platform_permissions: string[]
  support_sessions: SupportSessionResource[]
}

export interface LoginPayload {
  email: string
  password: string
  mfa_code?: string
  remember?: boolean
}

export type OrganizationResource = Resource<'organization', {
  name: string
  slug: string
  legal_name: string | null
  vat_number: string | null
  company_number: string | null
  billing_email: string | null
  country_code: string
  default_locale: string
  timezone: string
  status: OrganizationStatus
  security: { require_mfa: boolean }
  created_at: string | null
}>

export interface RoleRef {
  id: string
  key: string
  name: string
  event_id: number | null
}

export type MembershipResource = Resource<'membership', {
  kind: MembershipKind
  status: MembershipStatus
  joined_at: string | null
  user?: { id: string; name: string; email: string; mfa_enabled: boolean }
  roles?: RoleRef[]
}>

export type InvitationResource = Resource<'invitation', {
  email: string
  kind: MembershipKind
  status: InvitationStatus
  expires_at: string
  accepted_at: string | null
  revoked_at: string | null
  roles?: RoleRef[]
  created_at: string | null
}>

export type RoleResource = Resource<'role', {
  key: string
  name: string
  description: string | null
  scope_type: string
  is_system: boolean
  is_custom: boolean
  permissions?: string[]
}>

export type ApiCredentialStatus = 'active' | 'expired' | 'revoked'

export interface ApiCredentialAttributes {
  name: string
  key_prefix: string
  scopes: string[]
  status: ApiCredentialStatus
  rate_limit_per_minute: number | null
  last_used_at: string | null
  expires_at: string | null
  revoked_at: string | null
  created_at: string | null
  /** Only present in the create/rotate response, exactly once. */
  key?: string
}

export type ApiCredentialResource = Resource<'api_credential', ApiCredentialAttributes>

export type SupportSessionResource = Resource<'support_session', {
  organization?: { id: string; name: string }
  reason: string
  access_level: SupportAccessLevel
  status: 'active' | 'ended' | 'expired'
  started_at: string
  expires_at: string
  ended_at: string | null
}>

export interface PermissionCatalog {
  permissions: { key: string; description: string; event_scopable: boolean; staff_only: boolean }[]
  api_scopes: string[]
}

export type EventStatus = 'draft' | 'scheduled' | 'published' | 'sales_paused' | 'sold_out' | 'completed' | 'cancelled'
export type TicketCategory =
  | 'standard' | 'early_bird' | 'regular' | 'late_bird' | 'vip' | 'backstage' | 'premium' | 'group' | 'combi'
  | 'free_registration' | 'day' | 'weekend' | 'season' | 'subscription' | 'presale' | 'membership'
export type TicketTypeStatus = 'draft' | 'active' | 'paused' | 'archived'

/** Times are UTC ISO 8601; `timezone` is the event's IANA zone for display. */
export type EventResource = Resource<'event', {
  name: string
  slug: string
  description: string | null
  status: EventStatus
  visibility: 'public' | 'unlisted' | 'private'
  starts_at: string
  ends_at: string
  doors_open_at: string | null
  timezone: string
  currency: string
  capacity: number | null
  max_tickets_per_order: number
  sales_starts_at: string | null
  sales_ends_at: string | null
  publish_at: string | null
  published_at: string | null
  cancelled_at: string | null
  venue: { id: string; name: string } | null
  translations: Record<string, { name: string; description: string | null }>
}>

export interface InventoryCounters {
  total: number
  reserved: number
  sold: number
  available: number
}

/** Prices are integer minor units, computed server-side. */
export type TicketTypeResource = Resource<'ticket_type', {
  code: string
  name: string
  description: string | null
  category: TicketCategory
  price_minor: number
  currency: string
  min_per_order: number
  max_per_order: number
  admits: number
  status: TicketTypeStatus
  visibility: 'public' | 'hidden'
  has_access_code: boolean
  sales_starts_at: string | null
  sales_ends_at: string | null
  inventory: InventoryCounters | null
  sales_channels: string[]
}>

export interface EventAvailability {
  event_id: string
  status: EventStatus
  currency: string
  ticket_types: (InventoryCounters & {
    ticket_type_id: string
    code: string
    name: string
    status: TicketTypeStatus
    current_price_minor: number
    currency: string
    on_sale: boolean
  })[]
}
