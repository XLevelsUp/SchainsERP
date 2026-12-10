import type { StockSource } from './stockSource'
// The Wastage Report and the Gold Wastage Report (2026-12-03):
// GET /stock/reports/wastage|gold-wastage (app, heads only) and
// /admin/reports/wastage|gold-wastage (console). The stock entries carrying
// wastage over a date range, OUT / IN; TOTAL = OUT - IN. Figures are
// 3-decimal strings.

export type WastageKind = 'fitem' | 'gold'

export interface WastageRow {
  /** 'stock' rows open in ID Wise; 'stock_in' rows (Stock In entries) have their own ids. */
  source: StockSource
  id: number
  item_id: number
  item_name: string
  grams: string
  touch: string
  /** null when the entry has no MTouch. */
  mtouch: string | null
  purity: string
  wastage: string
  wastage_purity: string
  given_by: string
  given_to: string
  remarks: string | null
  added_at: string | null
}

export interface WastageFigures {
  grams: string
  purity: string
  wastage: string
  wastage_purity: string
}

export interface WastageSection extends WastageFigures {
  rows: WastageRow[]
  count: number
}

export interface WastageReportResult {
  kind: WastageKind
  item_id: number | null
  from_date: string
  to_date: string
  out: WastageSection
  in: WastageSection
  total: WastageFigures
}

export interface WastageReportQuery {
  item_id?: number | null
  from_date?: string
  to_date?: string
}
