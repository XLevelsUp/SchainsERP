import {
  LayoutDashboard,
  Package,
  Users,
  Hand,
  Landmark,
  SlidersHorizontal,
  ScrollText,
  ArrowLeftRight,
  Coins,
  Banknote,
  CircleDollarSign,
  Wallet,
  FileText,
  ChartBar,
  ArrowUpDown,
  Activity,
  CalendarClock,
  CalendarRange,
  BookUser,
  FlaskConical,
  MoreHorizontal,
  ClipboardList,
  Building2,
  History,
  // Store, // the Retailers link's icon; put back with it (hidden 2026-12-16)
  UserRound,
  Shuffle,
  Repeat,
  ClipboardCheck,
  Scale,
  Droplets,
} from 'lucide-vue-next'
import type { AppPermission } from '@/types'
import type { NavGroup, NavItem, NavLink } from '@/types/nav'

// The sidebar a signed-in user gets (lib/appPermissions.ts): a link behind a
// permission they don't have is left out, and so is a group left empty.
// A head-only link (headOnly) is left out for anyone but a HEAD.
export function visibleNavItems(
  items: NavItem[],
  can: (permission: AppPermission) => boolean,
  isHead = false,
): NavItem[] {
  const shown = (link: NavLink) => (!link.permission || can(link.permission)) && (!link.headOnly || isHead)
  return items.flatMap((item): NavItem[] => {
    if (item.type === 'link') {
      return shown(item) ? [item] : []
    }
    const children = item.children.filter(shown)
    return children.length ? [{ ...item, children }] : []
  })
}

/**
 * The company group, in both logins (2026-11-24): headed with the company
 * name (the `company_name` setting). `base` is '' in the app and '/admin' in
 * the console. Roles History (2026-12-01), Customers and Employees
 * (2026-12-02) are built, heads only in the app (everyone's balances); the rest open
 * ComingSoonView until their screens come (COMING_SOON_PAGES).
 */
export const COMPANY_PAGES = [
  { slug: 'roles-history', label: 'Roles History', icon: History, headOnly: true },
  { slug: 'customers', label: 'Customers', icon: Users, headOnly: true },
  { slug: 'employees', label: 'Employees', icon: UserRound, headOnly: true },
  // 2026-12-02: every retailer's (PURCHASE role) balance, so heads only in the app.
  // Hidden in both logins (2026-12-16, "hide retailers page"): kept as a
  // comment, with its routes, to switch back on. The backend endpoints stay.
  // { slug: 'retailers', label: 'Retailers', icon: Store, headOnly: true },
  // 2026-12-10: every customer's FITEM Out and In (heads only in the app).
  { slug: 'customer-fitem', label: 'Customer FITEM', icon: Package, headOnly: true },
  // 2026-12-02: a new page in the group, every user's records (heads only in the app).
  { slug: 'completed-history', label: 'Completed History Report', icon: ClipboardCheck, headOnly: true },
  // 2026-12-02: the day's closing stock, everyone's balances (heads only in the app).
  { slug: 'closing-stock', label: 'Closing Stock', icon: Scale, headOnly: true },
] as const

export function companyGroup(companyName: string, base: '' | '/admin'): NavGroup {
  return {
    type: 'group',
    label: companyName,
    icon: Building2,
    children: COMPANY_PAGES.map(
      (p): NavLink => ({
        type: 'link',
        label: p.label,
        to: `${base}/company/${p.slug}`,
        icon: p.icon,
        // The console's admins see every page.
        ...(base === '' && 'headOnly' in p ? { headOnly: true } : {}),
      }),
    ),
  }
}

/** The company pages still waiting for their screens (Customers, Employees, Retailers built 2026-12-02). */
const BUILT_COMPANY_PAGES: readonly string[] = [
  'roles-history', 'customers', 'employees', 'retailers', 'customer-fitem', 'completed-history', 'closing-stock',
]
export const COMING_SOON_PAGES = COMPANY_PAGES.filter((p) => !BUILT_COMPANY_PAGES.includes(p.slug))

/**
 * The app's sidebar, in the order agreed on 2026-11-24 (Dashboard first since
 * 2026-12-16): Stocks, Cash
 * Management, Consolidated Report, Items OB CB, One Day Action Report,
 * (2026-11-25) Item Conversion Group History and Item Change History, the
 * company group, ID Wise, Phone Book. Every other screen sits in "More" at
 * the bottom, so nothing becomes unreachable.
 */
export function buildNavItems(companyName: string): NavItem[] {
  return [
    // The Dashboard (2026-12-16): first in both logins.
    { type: 'link', label: 'Dashboard', to: '/', icon: LayoutDashboard },
    { type: 'link', label: 'Stocks', to: '/stock', icon: Package },
    { type: 'link', label: 'Cash Management', to: '/cash-management', icon: ArrowLeftRight },
    { type: 'link', label: 'Consolidated Reports', to: '/consolidated-report', icon: ChartBar },
    { type: 'link', label: 'Items OB CB', to: '/items-obcb-report', icon: ChartBar },
    { type: 'link', label: 'One Day Action Report', to: '/one-day-action', icon: CalendarClock },
    // 2026-11-25: the Stocks page's Item Conversion / Item Change history,
    // each shown with its feature's permission.
    {
      type: 'link',
      label: 'Item Conversion Group History',
      to: '/item-conversion-group-history',
      icon: Shuffle,
      permission: 'is_item_conversion_need_shown',
    },
    {
      type: 'link',
      label: 'Item Change History',
      to: '/item-change-history',
      icon: Repeat,
      permission: 'is_item_change_need_shown',
    },
    companyGroup(companyName, ''),
    { type: 'link', label: 'ID Wise', to: '/id-wise-report', icon: ArrowUpDown },
    {
      type: 'link',
      label: 'Phone Book',
      to: '/phone-book',
      icon: BookUser,
      permission: 'is_phone_book_need_shown',
    },
    {
      type: 'group',
      label: 'More',
      icon: MoreHorizontal,
      // Users, Head Employee Mappings, Roles and Items are in the admin
      // console (admin/lib/nav.ts).
      children: [
        { type: 'link', label: 'Clients', to: '/clients', icon: Users },
        { type: 'link', label: 'Fitem Boxes', to: '/fitem-boxes', icon: Package },
        { type: 'link', label: 'System Settings', to: '/system-settings', icon: SlidersHorizontal },
        { type: 'link', label: 'Customer Touch', to: '/customer-touch', icon: Hand },
        { type: 'link', label: 'Customer Touch Mappings', to: '/customer-touch-mappings', icon: Hand },
        { type: 'link', label: 'Bank Details', to: '/bank-details', icon: Landmark },
        { type: 'link', label: 'System Logs', to: '/system-logs', icon: ScrollText },
        { type: 'link', label: 'Sale Gold', to: '/sale-gold', icon: Coins },
        { type: 'link', label: 'Purchase Gold', to: '/purchase-gold', icon: Wallet },
        { type: 'link', label: 'Cash To Gold', to: '/cash-to-gold', icon: Banknote },
        { type: 'link', label: 'Gold To Cash', to: '/gold-to-cash', icon: CircleDollarSign },
        { type: 'link', label: 'Stock Auto Entry', to: '/stock-auto-entry', icon: ArrowLeftRight },
        { type: 'link', label: 'Cash Transactions Report', to: '/cash-transactions-report', icon: ChartBar },
        // 2026-12-03: every entry with wastage, so heads only.
        { type: 'link', label: 'Wastage Report', to: '/wastage-report', icon: Droplets, headOnly: true },
        { type: 'link', label: 'Gold Wastage Report', to: '/gold-wastage-report', icon: Droplets, headOnly: true },
        { type: 'link', label: 'Metal Live', to: '/metal-live', icon: Activity },
        { type: 'link', label: 'Daywise Grand', to: '/daywise-grand', icon: CalendarRange },
        { type: 'link', label: 'Orders', to: '/orders', icon: ClipboardList },
        { type: 'link', label: 'Pages', to: '/pages', icon: FileText },
        { type: 'link', label: 'Metal Picker (Test)', to: '/metal-picker-test', icon: FlaskConical },
      ],
    },
  ]
}
