import type { RouteRecordRaw } from 'vue-router'
import AuthLayout from '@/components/layout/AuthLayout.vue'

// The master console (2026-12-30), under /master: the team that runs the
// system adds companies and their admins. Nothing in the app or the admin
// console links here.
export const masterRoutes: RouteRecordRaw[] = [
  {
    path: '/master/login',
    component: AuthLayout,
    meta: { realm: 'master', guestOnly: true },
    children: [{ path: '', name: 'master-login', component: () => import('./views/MasterLoginView.vue') }],
  },
  {
    path: '/master',
    component: () => import('./components/MasterShell.vue'),
    meta: { realm: 'master', requiresAuth: true },
    children: [
      { path: '', name: 'master-companies', component: () => import('./views/CompaniesView.vue') },
      { path: 'account', name: 'master-account', component: () => import('./views/MasterAccountView.vue') },
    ],
  },
]
