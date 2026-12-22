import type {
  StockSource,
  ConsolidatedQuery,
  ConsolidatedResult,
  IdWiseReportResult,
  Item,
  ItemChangeResult,
  ItemConversionGroupResult,
  ItemHistoryQuery,
  ItemsObcbQuery,
  ItemsObcbResult,
  OneDayActionQuery,
  OneDayActionResult,
  Role,
  BalanceSheet,
  ClosingStockItemSetting,
  ClosingStockResult,
  CompleteHistoryQuery,
  CompleteHistoryResult,
  CustomerFitemQuery,
  CustomerFitemResult,
  RolesHistoryResult,
  UserDetailListItem,
  WastageKind,
  WastageReportQuery,
  WastageReportResult,
} from '@/types'

import type { ApiClient } from './api'

// Where a report screen gets its data (2026-11-24). The app's screens use
// their own defaults (the signed-in head); the admin console passes its own
// source, built on /admin/reports, plus the heads to report on.

/** A head the admin console reports on (one section each). */
export interface ReportHead {
  id: number
  name: string
}

interface Lookups {
  loadUsers: () => Promise<UserDetailListItem[]>
  // The console (2026-12-11): a chosen head and its assigned users (Head
  // lists), what the user filters offer once the Head filter is set. The app
  // has no Head filter, so it leaves this out.
  loadUsersOfHead?: (headId: number) => Promise<UserDetailListItem[]>
  loadItems: () => Promise<Item[]>
}

export interface ItemsObcbSource extends Lookups {
  fetch: (query: ItemsObcbQuery) => Promise<ItemsObcbResult>
  exportCsv: (query: Omit<ItemsObcbQuery, 'page_no' | 'page_size'>) => Promise<void>
  // Whose /settings/company_name the print reads; the app's by default.
  companyApi?: ApiClient
}

export interface ConsolidatedSource extends Lookups {
  fetch: (query: ConsolidatedQuery) => Promise<ConsolidatedResult>
  // Whose /settings/company_name the prints read; the app's by default.
  companyApi?: ApiClient
}

export interface OneDayActionSource extends Lookups {
  fetch: (query: OneDayActionQuery) => Promise<OneDayActionResult>
  // The Role filter (2026-11-25).
  loadRoles: () => Promise<Role[]>
}

// Item Change History / Item Conversion Group History (2026-11-25).
export interface ItemChangeHistorySource {
  fetch: (query: ItemHistoryQuery) => Promise<ItemChangeResult>
  loadItems: () => Promise<Item[]>
}

export interface ItemConversionGroupSource {
  fetch: (query: ItemHistoryQuery) => Promise<ItemConversionGroupResult>
  loadItems: () => Promise<Item[]>
}

export interface IdWiseSource {
  fetch: (stockId: number, source?: StockSource) => Promise<IdWiseReportResult>
}

// Roles History (2026-12-01): the balances (each load with the special
// password, 2026-12-02) and the Role filter's roles.
export interface RolesHistorySource {
  fetch: (roleId: number | null, specialPassword: string) => Promise<RolesHistoryResult>
  loadRoles: () => Promise<Role[]>
}

// The company group's Customers and Employees pages (2026-12-02): each load
// with the special password.
export interface CompanySheetSource {
  fetch: (specialPassword: string) => Promise<BalanceSheet>
}
export type CustomersSource = CompanySheetSource
export type EmployeesSource = CompanySheetSource
export type RetailersSource = CompanySheetSource

// The Completed History Report (2026-12-02): each load with the special
// password; the User filter's users.
export interface CompleteHistorySource {
  fetch: (query: CompleteHistoryQuery, specialPassword: string) => Promise<CompleteHistoryResult>
  loadUsers: () => Promise<UserDetailListItem[]>
}

// Customer FITEM (2026-12-10): each load with the special password.
export interface CustomerFitemSource {
  fetch: (query: CustomerFitemQuery, specialPassword: string) => Promise<CustomerFitemResult>
}

// Closing Stock (2026-12-02): each request with the special password; the
// two settings answer with the refreshed report for the date.
export interface ClosingStockSource {
  fetch: (date: string, specialPassword: string) => Promise<ClosingStockResult>
  setPerGramPrice: (date: string, perGramPrice: string, specialPassword: string) => Promise<ClosingStockResult>
  setItemSettings: (date: string, items: ClosingStockItemSetting[], specialPassword: string) => Promise<ClosingStockResult>
}

// The Wastage Report and the Gold Wastage Report (2026-12-03).
export interface WastageReportSource {
  fetch: (kind: WastageKind, query: WastageReportQuery) => Promise<WastageReportResult>
  loadItems: () => Promise<Item[]>
}
