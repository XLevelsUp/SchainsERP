import { describe, expect, it } from 'vitest'
import {
  defaultWastageItemId,
  wastageCsv,
  wastageFigure,
  wastageItems,
  wastagePath,
  wastageQueryString,
} from '@/lib/wastageReport'
import type { Item, WastageReportResult, WastageRow } from '@/types'

// The Wastage Report and the Gold Wastage Report (2026-12-03).

const item = (item_id: number, item_name: string, is_need_fitem_shown: boolean) =>
  ({ item_id, item_name, is_need_fitem_shown }) as Item

const items = [item(1, 'Metal', false), item(9, 'GOLD', false), item(10, 'FITEM', true), item(11, 'FITEM(75%)', true)]

describe('the Wastage Report pages', () => {
  it('split the items: FITEM items on the Wastage Report, the rest on the Gold one, order kept', () => {
    expect(wastageItems('fitem', items).map((i) => i.item_name)).toEqual(['FITEM', 'FITEM(75%)'])
    expect(wastageItems('gold', items).map((i) => i.item_name)).toEqual(['Metal', 'GOLD'])
  })

  it('open the Gold Wastage Report on GOLD and the Wastage Report on every item', () => {
    expect(defaultWastageItemId('gold', items)).toBe(9)
    expect(defaultWastageItemId('gold', [item(1, 'Metal', false)])).toBeNull()
    expect(defaultWastageItemId('fitem', items)).toBeNull()
  })

  it('build the query and the page paths in both logins', () => {
    expect(wastageQueryString({ item_id: 9, from_date: '2026-12-02', to_date: '2026-12-02' })).toBe(
      '?item_id=9&from_date=2026-12-02&to_date=2026-12-02',
    )
    expect(wastageQueryString({ item_id: null })).toBe('')
    expect(wastagePath('fitem')).toBe('/wastage-report')
    expect(wastagePath('gold', '/admin')).toBe('/admin/gold-wastage-report')
  })

  it('show figures to 3 decimals, 0 when zero', () => {
    expect(wastageFigure('7.645')).toBe('7.645')
    expect(wastageFigure('0.000')).toBe('0')
    expect(wastageFigure('-0.037')).toBe('-0.037')
  })

  it('export both tables and the totals in one CSV, Stock In ids marked', () => {
    const row = (overrides: Partial<WastageRow>): WastageRow => ({
      source: 'stock', id: 5395, item_id: 10, item_name: 'FITEM', grams: '273.040', touch: '94.500', mtouch: '91.700',
      purity: '258.023', wastage: '7.645', wastage_purity: '7.645', given_by: 'NIHAA(MITHUN)', given_to: 'SAKTHI CHAINS',
      remarks: null, added_at: '2026-12-02 14:14:00', ...overrides,
    })
    const figures = (g: string, p: string, w: string, wp: string) => ({ grams: g, purity: p, wastage: w, wastage_purity: wp })
    const result: WastageReportResult = {
      kind: 'fitem', item_id: null, from_date: '2026-12-02', to_date: '2026-12-02',
      out: { rows: [row({})], count: 1, ...figures('273.040', '258.023', '7.645', '7.645') },
      in: { rows: [row({ source: 'stock_in', id: 26, mtouch: null })], count: 1, ...figures('273.040', '258.023', '7.645', '7.645') },
      total: figures('0.000', '0.000', '0.000', '0.000'),
    }
    const lines = wastageCsv(result).split('\n')
    expect(lines[0]).toBe(
      '"Side","ID","Item","Grams","Touch","MTouch","Purity","Wastage","Wastage Purity","Given By","Given To","Remarks","Added At"',
    )
    expect(lines[1]).toBe(
      '"OUT","5395","FITEM","273.040","94.500","91.700","258.023","7.645","7.645","NIHAA(MITHUN)","SAKTHI CHAINS","","2026-12-02 14:14:00"',
    )
    expect(lines[2].startsWith('"IN","IN-26","FITEM","273.040","94.500",""')).toBe(true)
    expect(lines.at(-1)).toBe('"TOTAL","","","0.000","","","0.000","0.000","0.000"')
  })
})
