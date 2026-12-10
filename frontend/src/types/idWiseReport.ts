import type { StockSource } from './stockSource'

// GET /stock/reports/id-wise?stock_id= — StockDetailsController::
// getIdWiseReport -> ReportService::getIdWiseStockReport (PR #33).
//
// Traces a stock row back to its parent lot and lists the lot row itself
// plus every transaction drawn from it (rows whose stock_in_id points at
// it), so the queried row is always somewhere in `transactions`. Not cached
// server-side (re-checked 2026-10-29).

export interface IdWiseStockSummary {
  queried_id: number
  source: StockSource
  queried_type: string
  item_name: string
}

export interface IdWiseLotDetails {
  lot_id: number
  item_name: string
  added_at: string
  original_grams: number
  purity: number
  touch: number
  current_balance: number
  lot_creator: string
}

export interface IdWiseQuantitySummary {
  total_received: number
  total_consumed: number
  reconciled_balance: number
  actual_balance: number
}

export interface IdWiseTransaction {
  id: number
  source: StockSource
  added_at: string
  item_name: string
  stock_type: string
  entry_type: string
  type: string
  grams: number
  touch: number
  mtouch: number
  wastage: number
  purity: number
  given_by: string
  given_to: string
  remarks: string | null
  item_remarks: string | null
  bill_id: number | null
}

export interface IdWiseReportResult {
  stock_summary: IdWiseStockSummary
  lot_details: IdWiseLotDetails
  quantity_summary: IdWiseQuantitySummary
  transactions: IdWiseTransaction[]
}
