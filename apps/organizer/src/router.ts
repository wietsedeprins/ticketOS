import { createRouter, createWebHistory, type Router, type RouteRecordRaw } from 'vue-router'
import type { Session } from '@ticketos/shared'

declare module 'vue-router' {
  interface RouteMeta {
    /** Requires a signed-in user; otherwise redirect to login. */
    auth?: boolean
    /** Only for signed-out visitors (login, register). */
    guest?: boolean
  }
}

export const routes: RouteRecordRaw[] = [
  { path: '/', name: 'organizations', component: () => import('./pages/OrganizationsPage.vue'), meta: { auth: true } },
  { path: '/organizations/:id/events/:eventId', name: 'event', component: () => import('./pages/EventPage.vue'), meta: { auth: true }, props: true },
  { path: '/organizations/:id', name: 'organization', component: () => import('./pages/OrganizationPage.vue'), meta: { auth: true }, props: true },
  { path: '/invitations/accept', name: 'invitation-accept', component: () => import('./pages/AcceptInvitationPage.vue'), meta: { auth: true } },
  { path: '/login', name: 'login', component: () => import('./pages/LoginPage.vue'), meta: { guest: true } },
  { path: '/register', name: 'register', component: () => import('./pages/RegisterPage.vue'), meta: { guest: true } },
  { path: '/forgot-password', name: 'forgot-password', component: () => import('./pages/ForgotPasswordPage.vue'), meta: { guest: true } },
  { path: '/reset-password', name: 'reset-password', component: () => import('./pages/ResetPasswordPage.vue') },
  { path: '/email-verified', name: 'email-verified', component: () => import('./pages/EmailVerifiedPage.vue') },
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

    if (to.meta.auth && me === null) {
      return { name: 'login', query: { redirect: to.fullPath } }
    }
    if (to.meta.guest && me !== null) {
      return safeRedirect(to.query.redirect)
    }
    return true
  })
}

export function createAppRouter(session: Session): Router {
  const router = createRouter({ history: createWebHistory(), routes })
  installAuthGuard(router, session)
  return router
}
