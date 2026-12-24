import { describe, expect, it } from 'vitest'
import { GMS_NEW_ROW_TOUCH, gmsMtouchWastage, gmsNet, gmsTotal, gmsTotals, gmsWastageGrams } from '@/lib/gmsEntry'
import { NUMERIC_WASTAGE_NEW_ROW_TOUCH, numericWastageShown } from '@/lib/numericWastage'

// The legacy "Create new Gms Entry" and "Add Numeric Wastages" dialogs (2026-12-24).
describe('GMS figures', () => {
  const row = { grams: 10, stone: 0.5, wastage: 2, hall_mark: 91.6, mtouch: 92 }

  it('works out net, wastage grams and the total as the legacy dialog', () => {
    expect(gmsNet(row)).toBeCloseTo(9.5)
    expect(gmsWastageGrams(row)).toBeCloseTo(0.19)
    // (9.5 + 0.19) × 91.6 ÷ 100 = 8.876 (3 decimals).
    expect(gmsTotal(row)).toBe(8.876)
  })

  it('MTouch Wastage = net × hallmark ÷ MTouch − net, negative when MTouch is above the hallmark', () => {
    // 9.5 × 91.6 ÷ 92 − 9.5 = −0.0413…
    expect(gmsMtouchWastage(row)).toBe(-0.041)
    expect(gmsMtouchWastage({ ...row, hall_mark: 92, mtouch: 91.6 })).toBe(0.041)
    expect(gmsMtouchWastage({ ...row, mtouch: 0 })).toBe(0)
  })

  it('has no total without a hallmark and no wastage grams at 0 %', () => {
    expect(gmsTotal({ ...row, hall_mark: 0 })).toBe(0)
    expect(gmsWastageGrams({ ...row, wastage: 0 })).toBe(0)
  })

  it('adds up the Total row, with the wastage grams for the brackets', () => {
    const t = gmsTotals([row, { ...row, grams: 5, stone: 0, wastage: 0 }, { grams: null, stone: null, wastage: null, hall_mark: null, mtouch: null }])
    expect(t.grams).toBeCloseTo(15)
    expect(t.stone).toBeCloseTo(0.5)
    expect(t.wastage).toBeCloseTo(2)
    expect(t.wastageGrams).toBeCloseTo(0.19)
    expect(t.total).toBeCloseTo(8.876 + 4.58)
  })

  it('starts a new row at 92', () => {
    expect(GMS_NEW_ROW_TOUCH).toBe(92)
  })
})

describe('Numeric Wastage figures', () => {
  it('stays blank until both the pieces and the wastage per piece are filled', () => {
    expect(numericWastageShown({ grams: 10, touch: 92, no_of_pcs: null, waste_total: 0.1 })).toBeNull()
    expect(numericWastageShown({ grams: 10, touch: 92, no_of_pcs: 4, waste_total: 0 })).toBeNull()
  })

  it('WValue = pcs × wastage; Total = (grams + WValue) × touch ÷ 100', () => {
    const shown = numericWastageShown({ grams: 10, touch: 92, no_of_pcs: 4, waste_total: 0.1 })
    expect(shown?.wvalue).toBeCloseTo(0.4)
    expect(shown?.total).toBeCloseTo(9.568)
  })

  it('starts the touch at 92', () => {
    expect(NUMERIC_WASTAGE_NEW_ROW_TOUCH).toBe(92)
  })
})
