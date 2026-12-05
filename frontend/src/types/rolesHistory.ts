// The company group's balance sheets: Roles History (2026-12-01) and
// Customers (2026-12-02). GET /stock/reports/roles-history|customers (heads)
// and /admin/reports/… (console). Every user's gold balance, split OUT
// (0 or more: they hold our gold) / IN (negative: we owe them) by the purity
// sign, TOTAL = OUT + IN. Figures are decimal strings.

export interface BalanceSheetRow {
  user_id: number
  name: string
  role_id: number
  role_name: string
  category_name: 'GRAMS' | 'PURITY' | 'BOTH' | string
  // null: the user's category doesn't track it (shown blank, in no total).
  grams: string | null
  purity: string | null
  // purity / grams x 100; "0.000" when either is missing or the signs differ.
  percent: string
  last_txn_date: string | null
  // Outside vendors are the pink rows (Roles History).
  is_outside_vendor: boolean
  // Customers only: the stored order totals (Order Wgt, Pcs.).
  order_weight?: string
  order_pcs?: number
  // Retailers only (2026-12-02): the phone and the cash balance (2 decimals).
  phone_no?: string | null
  cash?: string
}

export interface BalanceSheetSection {
  rows: BalanceSheetRow[]
  count: number
  grams: string
  purity: string
  order_weight?: string
  order_pcs?: number
  cash?: string
}

export interface BalanceSheet {
  out: BalanceSheetSection
  in: BalanceSheetSection
  total: { grams: string; purity: string; order_weight?: string; order_pcs?: number; cash?: string }
}

export interface RolesHistoryResult extends BalanceSheet {
  role: { id: number; role: string } | null
}

/** The Customers page: the CUSTOMER role, with order totals. */
export type CustomersResult = BalanceSheet

/** The Employees page (2026-12-02): the EMPLOYEE role, figures to 4 decimals. */
export type EmployeesResult = BalanceSheet

/** The Retailers page (2026-12-02): the PURCHASE role, with phone and cash, sorted by purity. */
export type RetailersResult = BalanceSheet

// The Roles History names, kept for its callers.
export type RolesHistoryRow = BalanceSheetRow
export type RolesHistorySection = BalanceSheetSection
