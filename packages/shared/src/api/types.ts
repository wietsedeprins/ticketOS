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

/* ---------------- Storefront, orders & payments (Sprint 3) ---------------- */

export type OrderStatus = 'pending_payment' | 'paid' | 'partially_refunded' | 'refunded' | 'expired' | 'cancelled'
export type PaymentStatus = 'created' | 'creation_failed' | 'open' | 'pending' | 'paid' | 'failed' | 'canceled' | 'expired'
export type IssuedTicketStatus = 'active' | 'refunded' | 'revoked'
export type RefundStatus = 'requested' | 'processing' | 'refunded' | 'failed'
export type StorefrontChannel = 'marketplace' | 'organizer_store'
export type AvailabilityLevel = 'available' | 'limited' | 'sold_out'

export type StorefrontEvent = Resource<'storefront_event', {
  slug: string
  organization: { slug: string; name: string } | null
  name: string
  description: string | null
  terms: string | null
  status: EventStatus
  starts_at: string
  ends_at: string
  doors_open_at: string | null
  timezone: string
  currency: string
  max_tickets_per_order: number | null
  venue: { name: string; city: string | null; country_code: string | null } | null
}>

export interface StorefrontBranding {
  tagline: string | null
  primary_color: string | null
  accent_color: string | null
  support_email: string | null
}

export interface OrganizerStore {
  organization: { slug: string; name: string; branding: StorefrontBranding }
  events: StorefrontEvent[]
}

export interface StorefrontTicketType {
  id: string
  name: string
  description: string | null
  category: TicketCategory
  price_minor: number
  currency: string
  min_per_order: number
  max_per_order: number | null
  on_sale: boolean
  availability: AvailabilityLevel
}

export interface StorefrontEventDetail {
  event: StorefrontEvent
  channel: StorefrontChannel | null
  ticket_types: StorefrontTicketType[]
}

/** Checkout input: no prices, fees or totals; the server computes them. */
export interface CheckoutInput {
  organization: string
  event_id: string
  channel: StorefrontChannel
  items: { ticket_type_id: string; quantity: number }[]
  promotion_code?: string | null
  buyer: { email: string; first_name: string; last_name: string }
  locale?: string
  organizer_marketing_opt_in?: boolean
  terms_accepted: boolean
}

export type StorefrontOrder = Resource<'order', {
  order_number: string
  status: OrderStatus
  currency: string
  subtotal_minor: number
  discount_minor: number
  service_fee_minor: number
  tax_minor: number
  total_minor: number
  refunded_minor: number
  is_free: boolean
  locale: string
  expires_at: string
  paid_at: string | null
  buyer: { first_name: string | null; last_name: string | null }
  event: { id: string; slug: string; name: string; starts_at: string; timezone: string }
  items: { description: string; quantity: number; unit_price_minor: number; discount_minor: number; service_fee_minor: number; tax_minor: number; line_total_minor: number }[]
  payment: { id: string; status: PaymentStatus; checkout_url: string | null; attempt: number } | null
  tickets: { id: string; ticket_number: string; ticket_type: string; status: IssuedTicketStatus; qr_token: string | null }[]
  tickets_pdf_url: string | null
}>

export interface CheckoutResult {
  order: StorefrontOrder
  access_token: string
  payment_error: string | null
}

export type OrderResource = Resource<'order', {
  order_number: string
  status: OrderStatus
  event_id: string
  event_name: string
  sales_channel: string
  customer: { id: string; email: string; first_name: string; last_name: string }
  currency: string
  subtotal_minor: number
  discount_minor: number
  service_fee_minor: number
  tax_minor: number
  total_minor: number
  refunded_minor: number
  is_free: boolean
  expires_at: string
  paid_at: string | null
  cancelled_at: string | null
  created_at: string | null
}>

export type OrderDetail = Resource<'order', OrderResource['attributes'] & {
  items: { description: string; category: string; quantity: number; unit_price_minor: number; discount_minor: number; service_fee_minor: number; tax_rate_bp: number; service_fee_tax_rate_bp: number; tax_minor: number; line_total_minor: number }[]
  payments: { id: string; attempt: number; provider: string; settlement_model: 'platform' | 'organizer'; status: PaymentStatus; amount_minor: number; refunded_minor: number; failure_code: string | null; paid_at: string | null; created_at: string | null }[]
  refunds: { id: string; kind: 'order' | 'unallocated'; status: RefundStatus; amount_minor: number; reason: string | null; failure_code: string | null; ticket_ids: string[]; completed_at: string | null; created_at: string | null }[]
  tickets: { id: string; ticket_number: string; ticket_type: string; status: IssuedTicketStatus; issued_at: string; refunded_at: string | null }[]
  history: { from: string | null; to: string; reason: string | null; actor_type: string | null; at: string | null }[]
}>

export type RefundResource = Resource<'refund', {
  kind: 'order' | 'unallocated'
  status: RefundStatus
  amount_minor: number
  currency: string
  reason: string | null
  failure_code: string | null
  completed_at: string | null
  created_at: string | null
}>
