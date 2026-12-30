import { describe, expect, it } from 'vitest'
import { buildAdminNavItems } from '@/admin/lib/nav'
import { companyNameFrom, companyReportTitle, DEFAULT_COMPANY_NAME } from '@/lib/companyName'
import { buildNavItems, visibleNavItems } from '@/lib/nav'
import type { NavItem } from '@/types/nav'

const labels = (items: NavItem[]) => items.map((i) => i.label)
const group = (items: NavItem[], label: string) => {
  const found = items.find((i) => i.type === 'group' && i.label === label)
  if (!found || found.type !== 'group') throw new Error(`no group ${label}`)
  return found
}

// Retailers is hidden in both logins (2026-12-16).
const COMPANY_CHILDREN = ['Roles History', 'Customers', 'Employees', 'Customer FITEM', 'Completed History Report', 'Closing Stock']

describe('the side menus (2026-11-24)', () => {
  it('orders the app menu as agreed, the company group named from the setting, the rest under More', () => {
    const items = buildNavItems('NIHAA JEWELS')
    expect(labels(items)).toEqual([
      'Dashboard',
      'Stocks',
      'Cash Management',
      'Consolidated Reports',
      'Items OB CB',
      'One Day Action Report',
      'Item Conversion Group History',
      'Item Change History',
      'NIHAA JEWELS',
      'ID Wise',
      'Phone Book',
      'More',
    ])
    expect(group(items, 'NIHAA JEWELS').children.map((c) => [c.label, c.to])).toEqual([
      ['Roles History', '/company/roles-history'],
      ['Customers', '/company/customers'],
      ['Employees', '/company/employees'],
      ['Customer FITEM', '/company/customer-fitem'],
      ['Completed History Report', '/company/completed-history'],
      ['Closing Stock', '/company/closing-stock'],
    ])
    // Nothing became unreachable; Items moved to the console (2026-11-24).
    expect(group(items, 'More').children.map((c) => c.to)).toEqual(
      expect.arrayContaining(['/system-settings', '/customer-touch', '/metal-live', '/orders']),
    )
  })

  it('puts the Dashboard first in both logins, for everyone, and no longer under More (2026-12-16)', () => {
    const app = buildNavItems('X')
    expect(app[0]).toMatchObject({ type: 'link', label: 'Dashboard', to: '/' })
    expect(group(app, 'More').children.map((c) => c.to)).not.toContain('/')
    // No permission and not heads only: every signed-in user has it.
    expect(visibleNavItems(app, () => false, false)[0]).toMatchObject({ label: 'Dashboard', to: '/' })
    expect(buildAdminNavItems('X')[0]).toMatchObject({ type: 'link', label: 'Dashboard', to: '/admin' })
  })

  it('shows the Wastage Reports under More to heads only (2026-12-03)', () => {
    const more = (isHead: boolean) => {
      const found = visibleNavItems(buildNavItems('X'), () => true, isHead).find((i) => i.type === 'group' && i.label === 'More')
      return found && found.type === 'group' ? found.children.map((c) => c.to) : []
    }
    expect(more(true)).toEqual(expect.arrayContaining(['/wastage-report', '/gold-wastage-report']))
    expect(more(false)).not.toContain('/wastage-report')
    expect(more(false)).not.toContain('/gold-wastage-report')
  })

  it('no longer offers Items in the app', () => {
    const more = group(buildNavItems('X'), 'More')
    expect(more.children.map((c) => c.to)).not.toContain('/items')
  })

  it('still hides Phone Book without its permission', () => {
    const items = visibleNavItems(buildNavItems('X'), () => false)
    expect(labels(items)).not.toContain('Phone Book')
    expect(labels(visibleNavItems(buildNavItems('X'), () => true))).toContain('Phone Book')
  })

  it('shows each item history page only with its Stocks page feature (2026-11-25)', () => {
    const shown = (granted: string[]) =>
      labels(visibleNavItems(buildNavItems('X'), (p) => granted.includes(p))).filter((l) => l.startsWith('Item '))
    expect(shown([])).toEqual([])
    expect(shown(['is_item_conversion_need_shown'])).toEqual(['Item Conversion Group History'])
    expect(shown(['is_item_change_need_shown'])).toEqual(['Item Change History'])
    expect(shown(['is_item_conversion_need_shown', 'is_item_change_need_shown'])).toEqual([
      'Item Conversion Group History',
      'Item Change History',
    ])
    // The console's links have no permission: admins see every head's.
    const admin = buildAdminNavItems('X').filter((i) => i.label.startsWith('Item ') && i.type === 'link')
    expect(admin.map((i) => (i.type === 'link' ? [i.to, i.permission] : []))).toEqual([
      ['/admin/item-conversion-group-history', undefined],
      ['/admin/item-change-history', undefined],
    ])
  })

  it('orders the admin menu as agreed, with Salary and the company group', () => {
    const items = buildAdminNavItems('NIHAA JEWELS')
    expect(labels(items)).toEqual([
      'Dashboard',
      'Roles',
      'Phone Book',
      'Users',
      'ID Wise',
      'One Day Action Report',
      'Item Conversion Group History',
      'Item Change History',
      'Consolidated Reports',
      'Items OB CB',
      'Wastage Report',
      'Gold Wastage Report',
      'NIHAA JEWELS',
      'Customer Touch',
      'Items',
      'Salary',
      'Head Employee Mappings',
      'My account',
    ])
    const company = group(items, 'NIHAA JEWELS')
    expect(company.children.map((c) => c.label)).toEqual(COMPANY_CHILDREN)
    expect(company.children.every((c) => c.to.startsWith('/admin/company/'))).toBe(true)
    // Salary is a group of the three legacy pages (2026-12-10).
    expect(group(items, 'Salary').children.map((c) => [c.label, c.to])).toEqual([
      ['Salary Components', '/admin/salary/components'],
      ['Salary Details', '/admin/salary/details'],
      ['Salary Given Details', '/admin/salary/given'],
    ])
  })

  it('falls back to a plain name when the setting is missing or not text', () => {
    expect(companyNameFrom(' NIHAA JEWELS ')).toBe('NIHAA JEWELS')
    expect(['NIHAA JEWELS', 'Sakthi Chains'].map(companyReportTitle)).toEqual(['Nihaa Customer Report', 'Sakthi Customer Report'])
    expect(companyNameFrom('')).toBe(DEFAULT_COMPANY_NAME)
    expect(companyNameFrom(null)).toBe(DEFAULT_COMPANY_NAME)
    expect(companyNameFrom([1])).toBe(DEFAULT_COMPANY_NAME)
  })
})

describe('Roles History (2026-12-01)', () => {
  const companyLinks = (items: NavItem[]) => {
    const found = items.find((i) => i.type === 'group' && i.label === 'X')
    return found && found.type === 'group' ? found.children.map((c) => c.label) : []
  }

  it('shows the app links to heads only, since they list everyone\'s balances (Customers and Employees too, 2026-12-02)', () => {
    expect(companyLinks(visibleNavItems(buildNavItems('X'), () => true, true))).toEqual([
      'Roles History',
      'Customers',
      'Employees',
      'Customer FITEM',
      'Completed History Report',
      'Closing Stock',
    ])
    // Retailers was heads only too (2026-12-02); hidden in both logins since 2026-12-16.
    // Customer FITEM too (2026-12-10): every customer's FITEM. Nothing is left for others.
    expect(companyLinks(visibleNavItems(buildNavItems('X'), () => true, false))).toEqual([])
    // Left out, isHead counts as false.
    expect(companyLinks(visibleNavItems(buildNavItems('X'), () => true))).not.toContain('Roles History')
  })

  it('gives the console link no head rule: admins see every user', () => {
    const company = buildAdminNavItems('X').find((i) => i.type === 'group' && i.label === 'X')
    const link = company && company.type === 'group' ? company.children.find((c) => c.label === 'Roles History') : undefined
    expect(link?.to).toBe('/admin/company/roles-history')
    expect(link?.headOnly).toBeUndefined()
  })
})
