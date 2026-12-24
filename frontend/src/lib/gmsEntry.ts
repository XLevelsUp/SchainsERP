/*
|--------------------------------------------------------------------------
| GMS OUT / IN figures: the legacy "Create new Gms Entry" dialog (2026-12-24)
|--------------------------------------------------------------------------
| Read off the legacy dialog's own code (calculateTotal):
|   net             = grams − stone              (thread is always 0 there)
|   MTouch Wastage  = net × Hallmark ÷ MTouch − net   (3 decimals; can be negative)
|   wastage grams   = net × Wastage % ÷ 100      (0 when the % is 0)
|   Total (purity)  = (net + wastage grams) × Hallmark ÷ 100   (0 without a Hallmark)
| The server works out the purity the same way (StockOutService::createGmsOut,
| StockInService::createGmsIn); MTouch Wastage is sent as worked out here.
| The Total row's wastage in brackets is the rows' wastage grams added up
| (the legacy adds a running % instead, which only agrees for one row).
|--------------------------------------------------------------------------
*/

export interface GmsFigures {
  grams: number | null
  stone: number | null
  wastage: number | null
  hall_mark: number | null
  mtouch: number | null
}

/** A new row's Hallmark and MTouch before an item is picked (legacy afterInsert). */
export const GMS_NEW_ROW_TOUCH = 92

const n = (v: number | null | undefined) => (v == null || !Number.isFinite(v) ? 0 : v)
const round3 = (v: number) => Math.round(v * 1000) / 1000

export function gmsNet(row: GmsFigures): number {
  return n(row.grams) - n(row.stone)
}

export function gmsMtouchWastage(row: GmsFigures): number {
  const mtouch = n(row.mtouch)
  if (mtouch === 0) return 0
  const net = gmsNet(row)
  return round3((net * n(row.hall_mark)) / mtouch - net)
}

export function gmsWastageGrams(row: GmsFigures): number {
  const wastage = n(row.wastage)
  return wastage > 0 ? (gmsNet(row) * wastage) / 100 : 0
}

export function gmsTotal(row: GmsFigures): number {
  const hallMark = n(row.hall_mark)
  return hallMark > 0 ? round3(((gmsNet(row) + gmsWastageGrams(row)) * hallMark) / 100) : 0
}

export interface GmsTotals {
  grams: number
  stone: number
  /** The Wastage column's % added up, as the legacy Total row shows it. */
  wastage: number
  wastageGrams: number
  mtouchWastage: number
  total: number
}

export function gmsTotals(rows: GmsFigures[]): GmsTotals {
  const t: GmsTotals = { grams: 0, stone: 0, wastage: 0, wastageGrams: 0, mtouchWastage: 0, total: 0 }
  for (const row of rows) {
    t.grams += n(row.grams)
    t.stone += n(row.stone)
    t.wastage += n(row.wastage)
    t.wastageGrams += gmsWastageGrams(row)
    t.mtouchWastage += gmsMtouchWastage(row)
    t.total += gmsTotal(row)
  }
  return t
}
