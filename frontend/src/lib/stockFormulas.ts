/*
|--------------------------------------------------------------------------
| The legacy Stocks screen's figures (agreed 2026-12-24)
|--------------------------------------------------------------------------
| Screen previews only: the server works every figure out again itself
| (StockOutService, StockInService, AutoEntryService), so these mirror it and never decide what is saved.
|
|  NEW OUT / IN  wastage = grams × waste % ÷ 100
|                purity  = (grams + wastage) × touch ÷ 100
|                (until 2026-12-24: grams × touch ÷ 100 + wastage)
|  Fitem OUT/IN  wastage = grams × (touch − MTouch) ÷ 100
|                total   = grams × touch ÷ 100
|  Item Change   total   = grams × touch ÷ 100 (one touch)
|  Item Conv.    total   = grams × touch ÷ req touch, alloy = total − grams
|  Availability  "Stock Not Available" when the item's grams are below zero
|                or below what is asked for.
|--------------------------------------------------------------------------
*/

const n = (value: number | null | undefined) => (value == null || !Number.isFinite(value) ? 0 : value)

export function stockOutWastage(grams: number | null, wastePercent: number | null): number {
  return (n(grams) * n(wastePercent)) / 100
}

/** Legacy: 0 when no touch is typed. */
export function stockOutPurity(grams: number | null, touch: number | null, wastePercent: number | null): number {
  if (!(n(touch) > 0)) return 0
  return ((n(grams) + stockOutWastage(grams, wastePercent)) * n(touch)) / 100
}

export interface FitemFigures {
  wastage: number
  total: number
}

/** null until grams, touch and MTouch are all typed (the legacy fields stay blank). */
export function fitemFigures(grams: number | null, touch: number | null, mtouch: number | null): FitemFigures | null {
  if (grams == null || touch == null || mtouch == null) return null
  return { wastage: (grams * (touch - mtouch)) / 100, total: (grams * touch) / 100 }
}

export function itemChangeTotal(grams: number | null, touch: number | null): number {
  return (n(grams) * n(touch)) / 100
}

export interface ConversionFigures {
  total: number
  alloy: number
}

/** null until grams, touch and a req touch above 0 are typed. */
export function conversionFigures(grams: number | null, touch: number | null, reqTouch: number | null): ConversionFigures | null {
  if (grams == null || touch == null || reqTouch == null || !(reqTouch > 0)) return null
  const total = (grams * touch) / reqTouch
  return { total, alloy: total - grams }
}

/** The legacy rule: refused when the item holds less than 0 or less than asked. */
export function exceedsAvailable(available: number | null | undefined, asked: number): boolean {
  if (available == null) return false // balances not loaded: the server still checks
  return available < 0 || available < asked
}

/** Grams asked for per item across rows (the server adds the whole request up the same way). */
export function gramsByItem<T>(rows: T[], itemOf: (row: T) => number | null, gramsOf: (row: T) => number | null): Map<number, number> {
  const totals = new Map<number, number>()
  for (const row of rows) {
    const itemId = itemOf(row)
    if (itemId == null) continue
    totals.set(itemId, (totals.get(itemId) ?? 0) + n(gramsOf(row)))
  }
  return totals
}

export function stockNotAvailableMessage(itemName: string, available: number): string {
  return `Stock Not Available: ${itemName} has ${available.toFixed(3)} g.`
}
