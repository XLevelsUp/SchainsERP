import { describe, expect, it } from 'vitest'
import {
  conversionFigures,
  exceedsAvailable,
  fitemFigures,
  gramsByItem,
  itemChangeTotal,
  stockNotAvailableMessage,
  stockOutPurity,
  stockOutWastage,
} from '@/lib/stockFormulas'

describe('legacy Stocks screen figures (2026-12-24)', () => {
  it('NEW OUT: purity adds the wastage before the touch', () => {
    // 10 g at 92 with 2 % waste: wastage 0.2, purity (10 + 0.2) × 0.92 = 9.384.
    expect(stockOutWastage(10, 2)).toBeCloseTo(0.2, 10)
    expect(stockOutPurity(10, 92, 2)).toBeCloseTo(9.384, 10)
    // Not the old rule (9.2 + 0.2 = 9.4).
    expect(stockOutPurity(10, 92, 2)).not.toBeCloseTo(9.4, 5)
    // No touch typed: 0, as the legacy screen.
    expect(stockOutPurity(10, null, 2)).toBe(0)
    expect(stockOutPurity(10, 0, 2)).toBe(0)
    expect(stockOutPurity(null, 92, null)).toBe(0)
  })

  it('Fitem OUT: wastage from touch − MTouch, total from the touch', () => {
    const f = fitemFigures(10, 92, 91.7)!
    expect(f.wastage).toBeCloseTo(0.03, 10)
    expect(f.total).toBeCloseTo(9.2, 10)
    expect(fitemFigures(10, null, 91.7)).toBeNull()
    // Touch below MTouch gives a negative wastage, as the legacy screen.
    expect(fitemFigures(10, 91, 91.7)!.wastage).toBeCloseTo(-0.07, 10)
  })

  it('Item Change: one touch', () => {
    expect(itemChangeTotal(10, 90)).toBeCloseTo(9, 10)
    expect(itemChangeTotal(null, 90)).toBe(0)
  })

  it('Item Conversion: total and alloy', () => {
    const f = conversionFigures(10, 90, 75)!
    expect(f.total).toBeCloseTo(12, 10)
    expect(f.alloy).toBeCloseTo(2, 10)
    expect(conversionFigures(10, 90, 0)).toBeNull()
    expect(conversionFigures(10, 90, null)).toBeNull()
  })

  it('Stock Not Available: below zero or below what is asked', () => {
    expect(exceedsAvailable(50, 50)).toBe(false)
    expect(exceedsAvailable(50, 50.001)).toBe(true)
    expect(exceedsAvailable(-0.006, 0)).toBe(true)
    expect(exceedsAvailable(null, 1000)).toBe(false) // not loaded: the server checks
    expect(stockNotAvailableMessage('GOLD', 1)).toBe('Stock Not Available: GOLD has 1.000 g.')
  })

  it('adds grams up per item over the rows', () => {
    const rows = [
      { item: 1, grams: 30 },
      { item: 1, grams: 30 },
      { item: 2, grams: null },
      { item: null, grams: 5 },
    ]
    const totals = gramsByItem(rows, (r) => r.item, (r) => r.grams)
    expect(totals.get(1)).toBe(60)
    expect(totals.get(2)).toBe(0)
    expect(totals.size).toBe(2)
  })
})
