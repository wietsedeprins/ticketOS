import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'
import { storefrontApi } from './api'

export const routes: RouteRecordRaw[] = [
  { path: '/', name: 'marketplace', component: () => import('./pages/MarketplacePage.vue') },
  { path: '/o/:org', name: 'store', component: () => import('./pages/StorePage.vue'), props: true },
  { path: '/o/:org/e/:event', name: 'event', component: () => import('./pages/EventPage.vue'), props: true },
  { path: '/orders/:order', name: 'order', component: () => import('./pages/OrderPage.vue'), props: true },
  // PSP return URL. Landing here proves nothing: the page polls the server.
  { path: '/orders/:order/return', name: 'order-return', component: () => import('./pages/OrderPage.vue'), props: true },
  { path: '/:pathMatch(.*)*', redirect: '/' },
]

/** Host names of TicketOS itself; any other host is an organizer's custom domain. */
const platformHosts = (import.meta.env.VITE_STOREFRONT_HOSTS ?? 'localhost,127.0.0.1').split(',').map((h: string) => h.trim().toLowerCase())

export function isCustomDomain(host: string): boolean {
  return !platformHosts.includes(host.toLowerCase())
}

export function createAppRouter() {
  const router = createRouter({ history: createWebHistory(), routes })
  let customStore: string | null | undefined

  // On a verified custom domain the root shows that organizer's webshop.
  router.beforeEach(async (to) => {
    if (to.name !== 'marketplace' || !isCustomDomain(window.location.hostname)) return true
    if (customStore === undefined) {
      customStore = await storefrontApi.resolveDomain(window.location.hostname).catch(() => null)
    }
    return customStore ? { name: 'store', params: { org: customStore } } : true
  })

  return router
}
