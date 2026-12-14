import { createRouter, createWebHistory, type Router, type RouteRecordRaw } from 'vue-router'
import type { Session } from '@ticketos/shared'

declare module 'vue-router' {
  interface RouteMeta {
    auth?: boolean
    guest?: boolean
  }
}

export const routes: RouteRecordRaw[] = [
  { path: '/', name: 'dashboard', component: () => import('./pages/DashboardPage.vue'), meta: { auth: true } },
  { path: '/support/:sessionId', name: 'support', component: () => import('./pages/SupportOrganizationPage.vue'), meta: { auth: true }, props: true },
  { path: '/login', name: 'login', component: () => import('./pages/LoginPage.vue'), meta: { guest: true } },
  { path: '/status', name: 'status', component: () => import('./pages/HomePage.vue') },
  { path: '/:pathMatch(.*)*', redirect: '/' },
]

/** Same-origin relative path only: prevents open redirects via ?redirect=. */
export function safeRedirect(value: unknown): string {
  return typeof value === 'string' && value.startsWith('/') && !value.startsWith('//') ? value : '/'
}

export function installAuthGuard(router: Router, session: Session): void {
  router.beforeEach(async (to) => {
    if (!to.meta.auth && !to.meta.guest) return true
    const me = await session.load().catch(() => null)
    if (to.meta.auth && me === null) return { name: 'login', query: { redirect: to.fullPath } }
    if (to.meta.guest && me !== null) return safeRedirect(to.query.redirect)
    return true
  })
}

export function createAppRouter(session: Session): Router {
  const router = createRouter({ history: createWebHistory(), routes })
  installAuthGuard(router, session)
  return router
}
