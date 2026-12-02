// Closing Stock (2026-12-02): GET /stock/reports/closing-stock (app, heads
// only) and /admin/reports/closing-stock (console). Figures are decimal
// strings (3 places for gold, 2 for money); null where the Per Gram Price
// isn't set yet, or NIL on the legacy screen.

/** A line whose rule is still to come: 0, marked pending. */
export interface ClosingStockPendingLine {
  purity: string
  grams: string
  pending: boolean
}

export interface ClosingStockSection {
  daily_wastage: ClosingStockPendingLine
  daily_gold_wastage: ClosingStockPendingLine
  per_day_expense: string
  per_day_salary: string
  stone_stock: ClosingStockPendingLine
  gms_stone_out: ClosingStockPendingLine
  complete_history_purity: string
  /** (Expense + Salary) / Per Gram Price. */
  cash_purity: string | null
  total: string | null
  /** Daily Wastage, Daily Gold Wastage, Stone Stock, Gms Stone Out, the fifth term. */
  answer_terms: string[]
  answer_wastage: string
  answer: string | null
  prev_day_stock: string
  /** True until Save Page exists: Prev Day Stock is 0 for now. */
  prev_day_stock_pending: boolean
  closing_stock: string | null
}

export interface ClosingStockComparison {
  role_cash: string | null
  role_gold: string
  actual: string | null
  difference: string | null
  status: 'excess' | 'shortage' | null
}

export interface HeadWiseItem {
  item_id: number
  item_name: string
  /** The Item Settings %; null = never set (counts as 0). */
  touch: string | null
  /** The heads' grams; null (NIL) when no head has the item. */
  total: string | null
  answer: string | null
}

export interface HeadWiseRow {
  user_id: number
  name: string
  cells: { item_id: number; grams: string | null }[]
  total: string
}

export interface HeadWiseReport {
  items: HeadWiseItem[]
  heads: HeadWiseRow[]
  grand_total: string
}

export interface RoleCashRow {
  key: string
  role_id: number | null
  label: string
  total: string | null
}

export interface RoleGoldRow {
  role_id: number
  label: string
  total: string | null
}

export interface ClosingStockResult {
  date: string
  per_gram_price: string | null
  closing: ClosingStockSection
  comparison: ClosingStockComparison
  head_wise: HeadWiseReport
  role_cash: { rows: RoleCashRow[]; total: string; answer: string | null }
  role_gold: { rows: RoleGoldRow[]; total: string }
}

export interface ClosingStockItemSetting {
  item_id: number
  touch: string | null
}
