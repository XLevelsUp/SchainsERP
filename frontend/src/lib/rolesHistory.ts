import { arrangeFields, type ColumnDef } from './columnPrefs'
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

export type BalanceColumnKey =
  | 'sno' | 'name' | 'grams' | 'purity' | 'cash' | 'percent' | 'order_weight' | 'order_pcs' | 'date'

/** The sheet's table columns for a page's options (OUT and IN share them). */
export function balanceSheetTableColumns(columns: BalanceSheetColumns) {
  const nameLabel = columns.withRole ? 'UserName' : 'Name'
  const all: (ColumnDef & { key: BalanceColumnKey; align: 'left' | 'right'; show?: boolean })[] = [
    { key: 'sno', label: 'S.No.', align: 'right', pinned: 'start' },
    { key: 'name', label: columns.withPhone ? `${nameLabel} & Phone` : nameLabel, align: 'left', locked: true },
    { key: 'grams', label: 'Grams', align: 'right', show: !columns.withoutGrams },
    { key: 'purity', label: 'Purity', align: 'right' },
    { key: 'cash', label: 'Cash Total', align: 'right', show: !!columns.withCash },
    { key: 'percent', label: 'Per(%)', align: 'right', show: !!columns.withPercent },
    { key: 'order_weight', label: 'Order Wgt', align: 'right', show: !!columns.withOrders },
    { key: 'order_pcs', label: 'Pcs.', align: 'right', show: !!columns.withOrders },
    { key: 'date', label: 'Date', align: 'left' },
  ]
  return all.filter((c) => c.show !== false)
}

/**
 * One file, both tables; the Side column says which (OUT / IN), then the
 * totals. A customised sheet writes its shown columns in its order (`keys`).
 */
export function balanceSheetCsv(sheet: BalanceSheet, columns: BalanceSheetColumns, keys?: string[] | null): string {
  const {
    withRole = false, withPercent = false, withOrders = false, withVendor = false,
    withoutGrams = false, withPhone = false, withCash = false,
  } = columns
  type Totals = BalanceSheet['total']
  interface Field {
    col: BalanceColumnKey
    header: string
    value: (row: BalanceSheetRow, index: number) => unknown
    total?: (t: Totals) => unknown
  }
  const all: (Field & { show?: boolean })[] = [
    { col: 'sno', header: 'S.No.', value: (_, index) => index + 1 },
    { col: 'name', header: withRole ? 'UserName' : 'Name', value: (r) => r.name },
    { col: 'name', header: 'Phone', value: (r) => r.phone_no ?? '', show: withPhone },
    { col: 'name', header: 'Role', value: (r) => r.role_name, show: withRole },
    { col: 'grams', header: 'Grams', value: (r) => r.grams ?? '', total: (t) => t.grams, show: !withoutGrams },
    { col: 'purity', header: 'Purity', value: (r) => r.purity ?? '', total: (t) => t.purity },
    { col: 'cash', header: 'Cash Total', value: (r) => r.cash ?? '', total: (t) => t.cash ?? '', show: withCash },
    // Per(%) has no total.
    { col: 'percent', header: 'Per(%)', value: (r) => r.percent, show: withPercent },
    { col: 'order_weight', header: 'Order Wgt', value: (r) => r.order_weight ?? '', total: (t) => t.order_weight ?? '', show: withOrders },
    { col: 'order_pcs', header: 'Pcs.', value: (r) => r.order_pcs ?? '', total: (t) => t.order_pcs ?? '', show: withOrders },
    { col: 'date', header: 'Date', value: (r) => r.last_txn_date ?? '' },
    { col: 'name', header: 'Outside Vendor', value: (r) => (r.is_outside_vendor ? 'YES' : 'NO'), show: withVendor },
  ]
  let fields = arrangeFields(all.filter((f) => f.show !== false), keys)
  // As it comes, Outside Vendor is the last column.
  if (!keys) fields = all.filter((f) => f.show !== false)

  const line = (side: string, row: BalanceSheetRow, index: number) => [side, ...fields.map((f) => f.value(row, index))]
  const totals = (label: string, t: Totals) => {
    const cells = [label, ...fields.map((f) => f.total?.(t) ?? '')]
    while (cells.length > 1 && cells[cells.length - 1] === '') cells.pop()
    return cells
  }
  return [
    ['Side', ...fields.map((f) => f.header)],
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
export function rolesHistoryCsv(result: RolesHistoryResult, withPercent: boolean, keys?: string[] | null): string {
  return balanceSheetCsv(result, { withRole: true, withPercent, withVendor: true }, keys)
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
