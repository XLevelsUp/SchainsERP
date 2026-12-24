// Customer FITEM (2026-12-10), a company group page in both logins:
// GET /stock/reports/customer-fitem (app, heads only) and
// /admin/reports/customer-fitem (console). Figures are 3-decimal strings.

export type CustomerFitemSide = 'out' | 'in'

/** One person's totals in the Out or In table. */
export interface CustomerFitemRow {
  user_id: number
  name: string
  /** How many entries make up the figures. */
  entries: number
  grams: string
  purity: string
  wastage: string
}

export interface CustomerFitemSection extends CustomerFitemFigures {
  rows: CustomerFitemRow[]
  count: number
}

export interface CustomerFitemFigures {
  /** The rows' grams added up. */
  grams: string
  purity: string
  wastage: string
  /** What the OUT / TOTAL / IN boxes show as Grams, as the legacy screen (2026-12-23). */
  grams_with_wastage: string
}

/** An entry behind the figures (the Details view, a person's ⓘ). */
export interface CustomerFitemEntry {
  side: CustomerFitemSide
  user_id: number
  user_name: string
  /** stock_details ids open in ID Wise; stock_in_details ids don't. */
  source: 'stock' | 'stock_in'
  id: number
  item_id: number
  item_name: string
  grams: string
  touch: string
  mtouch: string | null
  purity: string
  wastage: string
  given_by: string
  given_to: string
  remarks: string | null
  added_at: string | null
}

/** A person the Users filter offers, with the switches that list them. */
export interface CustomerFitemUser {
  user_id: number
  name: string
  out: boolean
  in: boolean
}

export interface CustomerFitemItem {
  item_id: number
  item_name: string
}

export interface CustomerFitemResult {
  item_ids: number[]
  user_ids: number[]
  /** null = from the first entry. */
  from_date: string | null
  to_date: string
  out: CustomerFitemSection
  in: CustomerFitemSection
  /** OUT − IN. */
  total: CustomerFitemFigures
  entries: CustomerFitemEntry[]
  users: CustomerFitemUser[]
  items: CustomerFitemItem[]
}

export interface CustomerFitemQuery {
  item_ids?: number[]
  user_ids?: number[]
  from_date?: string
  to_date?: string
}
