import type { HeadStockItem } from './headStock'

// The Dashboard (2026-12-16), the first menu item in both logins.
// App: GET /dashboard. Console: GET /admin/dashboard, special password on
// every load. Every figure comes from the code its report uses
// (App\Services\DashboardService): Head Stocks for balances, One Day
// Action's totals for today, the system logs for the latest actions.

/** A user's balance: Head Stocks (live) item rows and totals, plus cash and RTGS. */
export interface DashboardBalance {
  items: HeadStockItem[]
  totals: { grams: number; purity: number }
  /** `rak_cash_balance`. */
  cash: number
  /** `rak_rtgs_balance`. */
  rtgs: number
}

export interface DashboardStockLine {
  entries: number
  grams: number
  purity: number
}

export interface DashboardCashLine {
  entries: number
  amount: number
}

/** One Day Action's totals for one day: its Stock Report and Cash Management Report. */
export interface DashboardToday {
  date: string
  stock: DashboardStockLine & { in: DashboardStockLine; out: DashboardStockLine }
  /** `in` is the Receive group (Receive, Sale Gold, …), `out` the Pay group. */
  cash: { entries: number; in: DashboardCashLine; out: DashboardCashLine }
}

/** An item's balance summed over heads: the console's gold-by-item pie. */
export interface DashboardItemTotal {
  item_id: number
  item_name: string
  grams: number
  purity: number
}

/** One system log entry. */
export interface DashboardActivityRow {
  id: number
  module: string | null
  action: string | null
  description: string | null
  /** The admin's or the user's name ("System" when neither). */
  actor: string
  actor_type: 'admin' | 'user'
  /** "YYYY-MM-DD HH:MM:SS". */
  created_at: string | null
}

export interface DashboardActivity {
  /** `all`: everyone's actions (heads, the console); `own`: the user's own. */
  scope: 'all' | 'own'
  rows: DashboardActivityRow[]
}

export interface AppDashboard {
  date: string
  is_head: boolean
  balance: DashboardBalance
  today: DashboardToday
  /** The last 7 days' One Day Action totals, oldest first, today last (the daily bars). */
  trend: DashboardToday[]
  activity: DashboardActivity
}

export interface ConsoleDashboardHead extends DashboardBalance {
  user_id: number
  name: string
  is_active: boolean
}

export interface ConsoleDashboardRole {
  role_id: number
  role: string
  /** The role's own status. */
  role_active: boolean
  /** Its users (deleted left out), switched on and off. */
  active: number
  inactive: number
}

export interface ConsoleDashboard {
  date: string
  heads: ConsoleDashboardHead[]
  heads_total: { grams: number; purity: number; cash: number; rtgs: number }
  /** Every head's items added together, in Orders No order. */
  items_total: DashboardItemTotal[]
  today: DashboardToday
  trend: DashboardToday[]
  users_by_role: ConsoleDashboardRole[]
  activity: DashboardActivity
}
