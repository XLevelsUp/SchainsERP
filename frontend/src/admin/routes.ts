import type { RouteRecordRaw } from 'vue-router'
import AuthLayout from '@/components/layout/AuthLayout.vue'
import AdminShell from './components/AdminShell.vue'
import { COMING_SOON_PAGES } from '@/lib/nav'

// Same addresses as the app's report screens, under /admin.
const REPORT_PATHS = {
  'items-obcb': 'items-obcb-report',
  consolidated: 'consolidated-report',
  'one-day-action': 'one-day-action',
  'id-wise': 'id-wise-report',
  'item-conversion-groups': 'item-conversion-group-history',
  'item-changes': 'item-change-history',
} as const

export type AdminReport = keyof typeof REPORT_PATHS

// The admin console's screens, all under /admin. Admins create users,
// assign them to heads and create roles (agreed 2026-11-20); everything
// else stays with heads in the app. realm: 'admin' makes the guard check the admin session
// (see router/realms.ts).
export const adminRoutes: RouteRecordRaw[] = [
  {
    path: '/admin/login',
    component: AuthLayout,
    meta: { realm: 'admin', guestOnly: true },
    children: [
      { path: '', name: 'admin-login', component: () => import('./views/AdminLoginView.vue') },
    ],
  },
  {
    path: '/admin',
    component: AdminShell,
    meta: { realm: 'admin', requiresAuth: true },
    children: [
      // The Dashboard (2026-12-16), the console's first menu item and its home.
      { path: '', name: 'admin-dashboard', component: () => import('./views/AdminDashboardView.vue') },
      { path: 'users', name: 'admin-users', component: () => import('./views/UsersView.vue') },
      {
        path: 'head-employee-mappings',
        name: 'admin-head-employee-mappings',
        component: () => import('./views/HeadEmployeeMappingsView.vue'),
      },
      { path: 'roles', name: 'admin-roles', component: () => import('./views/RolesView.vue') },
      { path: 'phone-book', name: 'admin-phone-book', component: () => import('./views/PhoneBookView.vue') },
      // The heads' stock reports, for every head (2026-11-24).
      // Item Conversion / Item Change history added 2026-11-25.
      ...(Object.keys(REPORT_PATHS) as AdminReport[]).map((report) => ({
        path: REPORT_PATHS[report],
        name: `admin-${report}`,
        component: () => import('./views/reports/AdminReportPage.vue'),
        props: { report },
      })),
      // The Wastage Report and Gold Wastage Report (2026-12-03).
      {
        path: 'wastage-report',
        name: 'admin-wastage-report',
        component: () => import('./views/reports/AdminWastageReportPage.vue'),
      },
      {
        path: 'gold-wastage-report',
        name: 'admin-gold-wastage-report',
        component: () => import('./views/reports/AdminGoldWastageReportPage.vue'),
      },
      { path: 'items', name: 'admin-items', component: () => import('./views/ItemsView.vue') },
      {
        path: 'customer-touch',
        name: 'admin-customer-touch',
        component: () => import('./views/CustomerTouchAdminView.vue'),
      },
      // Roles History (2026-12-01): every user's balance.
      {
        path: 'company/roles-history',
        name: 'admin-company-roles-history',
        component: () => import('./views/reports/AdminRolesHistoryPage.vue'),
      },
      // Customers (2026-12-02): every customer's balance.
      {
        path: 'company/customers',
        name: 'admin-company-customers',
        component: () => import('./views/reports/AdminCustomersPage.vue'),
      },
      // Employees (2026-12-02): every employee's balance.
      {
        path: 'company/employees',
        name: 'admin-company-employees',
        component: () => import('./views/reports/AdminEmployeesPage.vue'),
      },
      // Retailers (2026-12-02): every retailer's balance.
      // Hidden 2026-12-16 (lib/nav.ts COMPANY_PAGES): the URL goes to /admin.
      // {
      //   path: 'company/retailers',
      //   name: 'admin-company-retailers',
      //   component: () => import('./views/reports/AdminRetailersPage.vue'),
      // },
      // The Completed History Report (2026-12-02): every user's records.
      {
        path: 'company/completed-history',
        name: 'admin-company-completed-history',
        component: () => import('./views/reports/AdminCompletedHistoryPage.vue'),
      },
      // Customer FITEM (2026-12-10): every listed person's FITEM Out and In.
      {
        path: 'company/customer-fitem',
        name: 'admin-company-customer-fitem',
        component: () => import('./views/reports/AdminCustomerFitemPage.vue'),
      },
      // Closing Stock (2026-12-02): every head's and role's figures.
      {
        path: 'company/closing-stock',
        name: 'admin-company-closing-stock',
        component: () => import('./views/reports/AdminClosingStockPage.vue'),
      },
      // Not built yet: the rest of the company group's pages.
      // Each asks for the special password on opening (2026-12-02).
      ...COMING_SOON_PAGES.map((p) => ({
        path: `company/${p.slug}`,
        name: `admin-company-${p.slug}`,
        meta: { title: p.label },
        component: () => import('./views/AdminCompanyComingSoonPage.vue'),
      })),
      // Salary (2026-12-10): the legacy Salary Components, Salary Details and
      // Salary Given Details. Each load asks for the special password.
      { path: 'salary', name: 'admin-salary', redirect: { name: 'admin-salary-details' } },
      {
        path: 'salary/components',
        name: 'admin-salary-components',
        component: () => import('./views/salary/SalaryComponentsView.vue'),
      },
      {
        path: 'salary/details',
        name: 'admin-salary-details',
        component: () => import('./views/salary/SalaryDetailsView.vue'),
      },
      {
        path: 'salary/given',
        name: 'admin-salary-given',
        component: () => import('./views/salary/SalaryGivenView.vue'),
      },
      {
        path: 'account',
        name: 'admin-account',
        component: () => import('./views/AdminAccountView.vue'),
      },
    ],
  },
  { path: '/admin/:pathMatch(.*)*', redirect: '/admin' },
]
