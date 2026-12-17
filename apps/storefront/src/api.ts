import {
  ApiClient,
  type CheckoutInput,
  type CheckoutResult,
  type OrganizerStore,
  type PageMeta,
  type StorefrontChannel,
  type StorefrontEvent,
  type StorefrontEventDetail,
  type StorefrontOrder,
} from '@ticketos/shared'
import { i18n } from './i18n'

/**
 * Same-origin API client; the dev server and production Nginx proxy /api
 * and /sanctum. On first-party hosts Sanctum treats the browser as stateful,
 * so state-changing calls carry the CSRF token.
 */
export const apiClient = new ApiClient({
  baseUrl: '/api/v1',
  locale: () => i18n.global.locale.value,
  csrfCookieUrl: '/sanctum/csrf-cookie',
})

const ORDER_TOKEN_HEADER = 'X-Order-Token'
const seg = encodeURIComponent

/** Public storefront calls. Prices, fees and availability always come from the server. */
export const storefrontApi = {
  async marketplace(cursor?: string) {
    const query = cursor ? `?page[cursor]=${seg(cursor)}` : ''
    const response = await apiClient.get<StorefrontEvent[]>(`/storefront/events${query}`)
    return { events: response.data, meta: response.meta as PageMeta }
  },
  async store(slug: string) {
    return (await apiClient.get<OrganizerStore>(`/storefront/organizations/${seg(slug)}`)).data
  },
  async event(slug: string, eventSlug: string, channel: StorefrontChannel) {
    return (await apiClient.get<StorefrontEventDetail>(`/storefront/organizations/${seg(slug)}/events/${seg(eventSlug)}?channel=${channel}`)).data
  },
  async checkout(input: CheckoutInput, idempotencyKey: string) {
    return (await apiClient.post<CheckoutResult>('/storefront/checkout', input, { idempotencyKey })).data
  },
  async order(orderId: string, token: string) {
    return (await apiClient.get<StorefrontOrder>(`/storefront/orders/${seg(orderId)}`, { headers: { [ORDER_TOKEN_HEADER]: token } })).data
  },
  async pay(orderId: string, token: string) {
    return (await apiClient.post<StorefrontOrder>(`/storefront/orders/${seg(orderId)}/payments`, undefined, { headers: { [ORDER_TOKEN_HEADER]: token } })).data
  },
  async resolveDomain(host: string) {
    return (await apiClient.get<{ organization: string }>(`/storefront/domains/resolve?host=${seg(host)}`)).data.organization
  },
}
