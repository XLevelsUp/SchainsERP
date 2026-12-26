import { describe, expect, it } from 'vitest'
import { defaultStockOutItemId, itemGramsLabel, legacyGrams, stockOutItemOptions } from '@/lib/stockOutItems'
import type { Item } from '@/types'

function item(item_id: number, item_name: string, order_no: number): Item {
  return { item_id, item_name, order_no } as Item
}

// As GET /items returns them: Orders No order.
const items = [item(1, 'Metal', 1), item(9, 'GOLD', 2), item(10, 'FITEM', 3), item(12, 'FITEM(H MADE)', 5), item(13, 'STONE', 6), item(14, 'ENAMAL', 7)]

describe('NEW OUT Item dropdown (legacy list)', () => {
  it('lists only the items the head holds, in Orders No order, read "NAME => grams"', () => {
    // Head Stocks order differs from Orders No on purpose.
    const held = new Map([[13, 43.138], [9, 414.011], [1, 1], [12, 0]])
    expect(stockOutItemOptions(items, held)).toEqual([
      { value: 1, label: 'Metal => 1' },
      { value: 9, label: 'GOLD => 414.011' },
      { value: 12, label: 'FITEM(H MADE) => 0' },
      { value: 13, label: 'STONE => 43.138' },
    ])
  })

  it('offers every item by name until the balances load (or when they can not be read)', () => {
    expect(stockOutItemOptions(items, null).map((o) => o.label)).toEqual(['Metal', 'GOLD', 'FITEM', 'FITEM(H MADE)', 'STONE', 'ENAMAL'])
  })

  it('writes grams as the legacy does: 3 decimals at most, no trailing zeros', () => {
    expect(legacyGrams(414.011)).toBe('414.011')
    expect(legacyGrams(1)).toBe('1')
    expect(legacyGrams(91.59)).toBe('91.59')
    expect(legacyGrams(0)).toBe('0')
    expect(legacyGrams(-0.0001)).toBe('0')
    expect(legacyGrams(-24.172)).toBe('-24.172')
  })

  it('starts a new row on GOLD when it is offered, by name', () => {
    expect(defaultStockOutItemId(items, stockOutItemOptions(items, new Map([[9, 0], [13, 1]])))).toBe(9)
    expect(defaultStockOutItemId(items, stockOutItemOptions(items, null))).toBe(9)
  })

  it('starts empty when the head holds no GOLD, or there is no GOLD item', () => {
    expect(defaultStockOutItemId(items, stockOutItemOptions(items, new Map([[13, 1]])))).toBeNull()
    const noGold = items.filter((i) => i.item_name !== 'GOLD')
    expect(defaultStockOutItemId(noGold, stockOutItemOptions(noGold, null))).toBeNull()
  })

  it('labels an item "NAME => grams" for the Fitem pop-up too, 0 when the head has no row', () => {
    const fitem = items[2]!
    expect(itemGramsLabel(fitem, new Map([[10, 9.253]]))).toBe('FITEM => 9.253')
    expect(itemGramsLabel(fitem, new Map())).toBe('FITEM => 0')
    expect(itemGramsLabel(fitem, null)).toBe('FITEM')
  })
})
