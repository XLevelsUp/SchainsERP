// The Completed History Report (2026-12-02), a company group page: GET
// /stock/reports/complete-history (heads) and /admin/reports/complete-history
// (console). Each row is one completed stretch of a user's stock ledger
// (complete_history). Figures are decimal strings.

export interface CompleteHistoryRow {
  complete_id: number
  user_id: number
  user_name: string | null
  from_stock_id: number | null
  to_stock_id: number | null
  closing_grams: string
  closing_purity: string
  rate: string
  hallmark: string
  amount: string
  added_by: number | null
  added_by_name: string | null
  added_at: string | null
}

export interface CompleteHistoryResult {
  records: CompleteHistoryRow[]
  count: number
  totals: { grams: string; purity: string; amount: string }
}

/** The legacy filters, each optional: User, From Date, To Date (YYYY-MM-DD, inclusive). */
export interface CompleteHistoryQuery {
  user_id?: number
  from_date?: string
  to_date?: string
}
