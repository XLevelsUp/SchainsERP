import { describe, expect, it } from 'vitest'
import { idWiseQuery, stockRowKey } from '@/lib/stockSource'

// Stock In / GMS In / Numeric Wastage In entries (stock_in_details) are
// numbered separately from stock_details (2026-12-10).
describe('stock row source', () => {
  it('keys rows by table and id, so equal ids never collide', () => {
    expect(stockRowKey('stock', 7)).toBe('stock-7')
    expect(stockRowKey('stock_in', 7)).toBe('stock_in-7')
    expect(stockRowKey(undefined, 7)).toBe('stock-7')
  })

  it('opens a Stock In entry in ID Wise with source=stock_in', () => {
    expect(idWiseQuery(7, 'stock')).toEqual({ stock_id: '7' })
    expect(idWiseQuery(7, 'stock_in')).toEqual({ stock_id: '7', source: 'stock_in' })
  })
})
