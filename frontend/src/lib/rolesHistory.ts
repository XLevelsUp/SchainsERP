import { api as appApi, type ApiClient, type ApiResponse } from './api'
import { specialPasswordHeaders } from './companyPassword'
import type { BalanceSheet, BalanceSheetRow, CustomersResult, EmployeesResult, RetailersResult, RolesHistoryResult } from '@/types'

// The company group's balance sheets (Roles History 2026-12-01, Customers
// 2026-12-02): the requests, the number formats and the CSV,
// shared by the app (/stock/reports, heads only) and the admin console
// (/reports on its own client). See types/rolesHistory.ts. Every load
// carries the special password (2026-12-02, lib/companyPassword.ts).

export function createRolesHistoryApi(client: ApiClient, prefix: string) {
  return {
    get: (roleId: number | null, specialPassword: string) =>
      client
        .get<ApiResponse<RolesHistoryResult>>(
          `${prefix}/roles-history${roleId ? `?role_id=${roleId}` : ''}`,
          specialPasswordHeaders(specialPassword),
        )
        .then((r) => r.data),
  }
}

export const rolesHistoryApi = createRolesHistoryApi(appApi, '/stock/reports')

// The company group's Customers page (2026-12-02): the CUSTOMER role, with
// order totals; every load with the special password.
export function createCustomersReportApi(client: ApiClient, prefix: string) {
  return {
    get: (specialPassword: string) =>
      client
        .get<ApiResponse<CustomersResult>>(`${prefix}/customers`, specialPasswordHeaders(specialPassword))
        .then((r) => r.data),
  }
}

export const customersReportApi = createCustomersReportApi(appApi, '/stock/reports')

// The company group's Employees page (2026-12-02): the EMPLOYEE role.
export function createEmployeesReportApi(client: ApiClient, prefix: string) {
  return {
    get: (specialPassword: string) =>
      client
        .get<ApiResponse<EmployeesResult>>(`${prefix}/employees`, specialPasswordHeaders(specialPassword))
        .then((r) => r.data),
  }
}

export const employeesReportApi = createEmployeesReportApi(appApi, '/stock/reports')

// The company group's Retailers page (2026-12-02): the PURCHASE role, with
// phone and cash.
export function createRetailersReportApi(client: ApiClient, prefix: string) {
  return {
    get: (specialPassword: string) =>
      client
        .get<ApiResponse<RetailersResult>>(`${prefix}/retailers`, specialPasswordHeaders(specialPassword))
        .then((r) => r.data),
  }
}

export const retailersReportApi = createRetailersReportApi(appApi, '/stock/reports')

/**
 * A balance as the legacy screen shows it: up to `places` decimals, trailing
 * zeros dropped, blank for a column the user doesn't track. A tiny negative
 * keeps its sign ("-0"), which is why it sits in IN.
 */
export function formatBalance(value: string | null | undefined, places = 3): string {
  if (value === null || value === undefined || value === '') return ''
  const n = Number(value)
  if (!Number.isFinite(n)) return ''
  const text = n.toLocaleString('en-US', { maximumFractionDigits: places, useGrouping: false })
  return Object.is(n, -0) || (n < 0 && !text.startsWith('-')) ? `-${text.replace(/^-/, '')}` : text
}

/** The heading over the tables: "Employee users", "Salary users", ...; "All users" without a role. */
export function rolesHistoryTitle(roleName: string | null | undefined): string {
  if (!roleName) return 'All users'
  return `${roleName.charAt(0).toUpperCase()}${roleName.slice(1).toLowerCase()} users`
}

function csvCell(value: unknown): string {
  return `"${String(value ?? '').replace(/"/g, '""')}"`
}

/** Which optional columns a sheet shows. */
export interface BalanceSheetColumns {
  withRole?: boolean
  withPercent?: boolean
  withOrders?: boolean
  withVendor?: boolean
  // Retailers (2026-12-02): no Grams column; the phone under the name; Cash Total.
  withoutGrams?: boolean
  withPhone?: boolean
  withCash?: boolean
}

/** One file, both tables; the Side column says which (OUT / IN), then the totals. */
export function balanceSheetCsv(sheet: BalanceSheet, columns: BalanceSheetColumns): string {
  const {
    withRole = false, withPercent = false, withOrders = false, withVendor = false,
    withoutGrams = false, withPhone = false, withCash = false,
  } = columns
  const header = [
    'Side', 'S.No.', withRole ? 'UserName' : 'Name', ...(withPhone ? ['Phone'] : []), ...(withRole ? ['Role'] : []),
    ...(withoutGrams ? [] : ['Grams']), 'Purity', ...(withCash ? ['Cash Total'] : []),
    ...(withPercent ? ['Per(%)'] : []), ...(withOrders ? ['Order Wgt', 'Pcs.'] : []), 'Date',
    ...(withVendor ? ['Outside Vendor'] : []),
  ]
  const line = (side: string, row: BalanceSheetRow, index: number) => [
    side,
    index + 1,
    row.name,
    ...(withPhone ? [row.phone_no ?? ''] : []),
    ...(withRole ? [row.role_name] : []),
    ...(withoutGrams ? [] : [row.grams ?? '']),
    row.purity ?? '',
    ...(withCash ? [row.cash ?? ''] : []),
    ...(withPercent ? [row.percent] : []),
    ...(withOrders ? [row.order_weight ?? '', row.order_pcs ?? ''] : []),
    row.last_txn_date ?? '',
    ...(withVendor ? [row.is_outside_vendor ? 'YES' : 'NO'] : []),
  ]
  const totals = (label: string, t: BalanceSheet['total']) => [
    label, '', '', ...(withPhone ? [''] : []), ...(withRole ? [''] : []), ...(withoutGrams ? [] : [t.grams]), t.purity,
    ...(withCash ? [t.cash ?? ''] : []),
    // Per(%) has no total; it's padded only to keep order totals in line.
    ...(withPercent && withOrders ? [''] : []), ...(withOrders ? [t.order_weight ?? '', t.order_pcs ?? ''] : []),
  ]
  return [
    header,
    ...sheet.out.rows.map((r, i) => line('OUT', r, i)),
    ...sheet.in.rows.map((r, i) => line('IN', r, i)),
    totals('OUT TOTAL', sheet.out),
    totals('IN TOTAL', sheet.in),
    totals('TOTAL', sheet.total),
  ]
    .map((cells) => cells.map(csvCell).join(','))
    .join('\n')
}

/** Roles History's export: role, Per(%) once a role is picked, outside vendors. */
export function rolesHistoryCsv(result: RolesHistoryResult, withPercent: boolean): string {
  return balanceSheetCsv(result, { withRole: true, withPercent, withVendor: true })
}

/** Saves a CSV in the browser. */
export function downloadCsv(csv: string, fileName: string) {
  const url = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }))
  const link = document.createElement('a')
  link.href = url
  link.download = fileName
  link.click()
  URL.revokeObjectURL(url)
}
