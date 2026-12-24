// One item row in the Stock Out form. waste_total (%) drives the wastage
// math; the Waste dropdown (waste_id, GET /wastage-types since 2026-12-24)
// only fills it. waste_value/purity are left for the backend to derive
// (StockOutService::createStockOut); the screen previews them with
// lib/stockFormulas.ts.
export interface StockOutItemInput {
  item_id: number | null
  grams: number | null
  touch: number | null
  // The Waste dropdown's pick (wastage_details, 2026-12-24); it fills
  // waste_total, which stays the figure the wastage is worked out from.
  waste_id: number | null
  waste_total: number | null
  remarks: string
  item_remarks: string
  // Per-item, not form-level — matches the API doc's payload shape (each
  // item in the `items` array carries its own added_at) and the legacy
  // screen's per-row Date-Time column.
  added_at: string
}

export interface StockOutFormValues {
  given_by: number | null
  given_to: number | null
  retailer_id: number | null
  items: StockOutItemInput[]
}

// A row as returned in the postStockOut response's `stocks` array.
export interface StockOutResultRow {
  stock_id: number
  item_id: number
  given_by: number
  given_to: number
  type: string
  entry_type: string
  stock_type: string
  grams: number
  touch: number
  purity: number
  waste_total: number
  waste_value: number
  balance: number
  bill_id: number
  added_at?: string
}

export interface StockOutResult {
  bill_id: number
  stocks: StockOutResultRow[]
}

// The NEW OUT Waste dropdown (GET /wastage-types): picking one fills the
// row's waste % with waste_value, which can still be typed over.
export interface WastageType {
  waste_id: number
  waste_name: string
  waste_value: number
}

// The NEW OUT Description dropdown (GET /item-descriptions): picking one
// fills the row's item remarks with the description.
export interface ItemDescription {
  id: number
  description: string
}

// The Fitem OUT / IN pop-up (POST /fitems): a stock movement of FITEM items
// with an MTouch per row; the server works out wastage and total.
export interface FitemItemInput {
  item_id: number | null
  grams: number | null
  touch: number | null
  mtouch: number | null
}

export interface FitemFormValues {
  given_by: number
  given_to: number
  items: FitemItemInput[]
}
