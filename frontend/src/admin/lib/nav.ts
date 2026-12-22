import {
  ArrowUpDown,
  BookUser,
  CalendarClock,
  ChartBar,
  Droplets,
  Gem,
  Hand,
  HandCoins,
  KeyRound,
  LayoutDashboard,
  ListChecks,
  ReceiptIndianRupee,
  WalletCards,
  Network,
  Repeat,
  ShieldCheck,
  Shuffle,
  UserCog,
} from 'lucide-vue-next'
import { companyGroup } from '@/lib/nav'
import type { NavItem } from '@/types/nav'

/**
 * The admin console's sidebar, in the order agreed on 2026-11-24 (Dashboard
 * first since 2026-12-16): Roles,
 * Phone Book, Users, ID Wise, One Day Action Report, (2026-11-25) Item
 * Conversion Group History, Item Change History, Consolidated Report,
 * Items OB CB, (2026-12-03) Wastage Report, Gold Wastage Report, the company group, Customer Touch, Salary — then Head
 * Employee Mappings and My account. Salary is a group (2026-12-10): Salary
 * Components, Salary Details and Salary Given Details, as in the legacy menu.
 */
export function buildAdminNavItems(companyName: string): NavItem[] {
  return [
    // The Dashboard (2026-12-16): first in both logins.
    { type: 'link', label: 'Dashboard', to: '/admin', icon: LayoutDashboard },
    { type: 'link', label: 'Roles', to: '/admin/roles', icon: ShieldCheck },
    { type: 'link', label: 'Phone Book', to: '/admin/phone-book', icon: BookUser },
    { type: 'link', label: 'Users', to: '/admin/users', icon: UserCog },
    { type: 'link', label: 'ID Wise', to: '/admin/id-wise-report', icon: ArrowUpDown },
    { type: 'link', label: 'One Day Action Report', to: '/admin/one-day-action', icon: CalendarClock },
    // Every head's Item Conversion / Item Change history (2026-11-25).
    {
      type: 'link',
      label: 'Item Conversion Group History',
      to: '/admin/item-conversion-group-history',
      icon: Shuffle,
    },
    { type: 'link', label: 'Item Change History', to: '/admin/item-change-history', icon: Repeat },
    { type: 'link', label: 'Consolidated Reports', to: '/admin/consolidated-report', icon: ChartBar },
    { type: 'link', label: 'Items OB CB', to: '/admin/items-obcb-report', icon: ChartBar },
    // 2026-12-03: every entry with wastage (Closing Stock's two wastage lines).
    { type: 'link', label: 'Wastage Report', to: '/admin/wastage-report', icon: Droplets },
    { type: 'link', label: 'Gold Wastage Report', to: '/admin/gold-wastage-report', icon: Droplets },
    companyGroup(companyName, '/admin'),
    { type: 'link', label: 'Customer Touch', to: '/admin/customer-touch', icon: Hand },
    // The Items page (2026-11-24), console only.
    { type: 'link', label: 'Items', to: '/admin/items', icon: Gem },
    {
      type: 'group',
      label: 'Salary',
      icon: HandCoins,
      children: [
        { type: 'link', label: 'Salary Components', to: '/admin/salary/components', icon: ListChecks },
        { type: 'link', label: 'Salary Details', to: '/admin/salary/details', icon: ReceiptIndianRupee },
        { type: 'link', label: 'Salary Given Details', to: '/admin/salary/given', icon: WalletCards },
      ],
    },
    { type: 'link', label: 'Head Employee Mappings', to: '/admin/head-employee-mappings', icon: Network },
    { type: 'link', label: 'My account', to: '/admin/account', icon: KeyRound },
  ]
}
