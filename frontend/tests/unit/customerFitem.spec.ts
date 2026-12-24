import { describe, expect, it } from 'vitest'
import {
  customerFitemCsv,
  customerFitemEntriesCsv,
  customerFitemQuery,
  customerFitemQueryString,
  defaultCustomerFitemFilters,
  entriesOf,
  monthStart,
} from '@/lib/customerFitem'
import { COMING_SOON_PAGES } from '@/lib/nav'
import type { CustomerFitemEntry, CustomerFitemResult } from '@/types'

// Customer FITEM (2026-12-10).

function entry(side: 'out' | 'in', userId: number, name: string, id: number, grams: string): CustomerFitemEntry {
  return {
    side, user_id: userId, user_name: name, source: 'stock', id, item_id: 10, item_name: 'FITEM',
    grams, touch: '90.000', mtouch: null, purity: grams, wastage: '0.500',
    given_by: 'HEAD', given_to: name, remarks: null, added_at: '2026-12-02 10:00:00',
  }
}

const result: CustomerFitemResult = {
  item_ids: [],
  user_ids: [],
  from_date: '2026-12-01',
  to_date: '2026-12-10',
  out: {
    rows: [
      { user_id: 2, name: 'LK', entries: 2, grams: '381.892', purity: '298.428', wastage: '6.492' },
      { user_id: 3, name: 'SAKTHI CHAINS', entries: 1, grams: '288.776', purity: '272.807', wastage: '8.000' },
    ],
    count: 2, grams: '670.668', purity: '571.235', wastage: '14.492', grams_with_wastage: '685.160',
  },
  in: {
    rows: [{ user_id: 3, name: 'SAKTHI CHAINS', entries: 1, grams: '16.900', purity: '16.224', wastage: '0.727' }],
    count: 1, grams: '16.900', purity: '16.224', wastage: '0.727', grams_with_wastage: '17.627',
  },
  total: { grams: '653.768', purity: '555.011', wastage: '13.765', grams_with_wastage: '667.533' },
  entries: [entry('out', 2, 'LK', 11, '200'), entry('out', 2, 'LK', 12, '181.892'), entry('in', 3, 'SAKTHI CHAINS', 13, '16.9')],
  users: [],
  items: [],
}

describe('Customer FITEM filters', () => {
  it('opens on the month so far, as the legacy screen does', () => {
    expect(monthStart('2026-12-10')).toBe('2026-12-01')
    const filters = defaultCustomerFitemFilters()
    expect(filters.from_date.endsWith('-01')).toBe(true)
    expect(filters.user_ids).toEqual([])
    expect(filters.item_ids).toEqual([])
  })

  it('sends only what is set, items and users as arrays', () => {
    expect(customerFitemQuery({ item_ids: [], user_ids: [], from_date: '', to_date: '' })).toEqual({})
    const query = customerFitemQuery({ item_ids: [10, 11], user_ids: [2, 3], from_date: '2026-12-01', to_date: '2026-12-10' })
    expect(customerFitemQueryString(query)).toBe(
      '?item_ids%5B%5D=10&item_ids%5B%5D=11&user_ids%5B%5D=2&user_ids%5B%5D=3&from_date=2026-12-01&to_date=2026-12-10',
    )
    expect(customerFitemQueryString({})).toBe('')
  })

  it("lists one person's entries on one side", () => {
    expect(entriesOf(result, 'out', 2).map((e) => e.id)).toEqual([11, 12])
    expect(entriesOf(result, 'in', 2)).toEqual([])
  })

  it('is built: no longer a coming-soon page', () => {
    expect(COMING_SOON_PAGES.map((p) => p.slug)).not.toContain('customer-fitem')
  })
})

describe('Customer FITEM export', () => {
  it('writes Out then In with a Side column, then OUT / IN / TOTAL as the boxes (grams with wastage)', () => {
    const lines = customerFitemCsv(result).split('\n')
    expect(lines[0]).toBe('"Side","S.No.","Name","Total Grams","Total Purity","Total Wastage","Entries"')
    expect(lines[1]).toBe('"Out","1","LK","381.892","298.428","6.492","2"')
    expect(lines[3]).toBe('"In","1","SAKTHI CHAINS","16.900","16.224","0.727","1"')
    expect(lines.slice(4)).toEqual([
      '"OUT","Total","","685.160","571.235","14.492",""',
      '"IN","Total","","17.627","16.224","0.727",""',
      '"TOTAL","Total","","667.533","555.011","13.765",""',
    ])
  })

  it('follows a customised table: only its shown columns, in order', () => {
    const lines = customerFitemCsv(result, ['name', 'wastage']).split('\n')
    expect(lines[0]).toBe('"Side","Name","Total Wastage"')
    expect(lines[1]).toBe('"Out","LK","6.492"')
    expect(lines.at(-1)).toBe('"TOTAL","Total","13.765"')
  })

  it('writes every entry for the Details view', () => {
    const lines = customerFitemEntriesCsv(result).split('\n')
    expect(lines).toHaveLength(4)
    expect(lines[0].startsWith('"Date","Out / In","Name","Item","Stock ID"')).toBe(true)
    expect(lines[3]).toContain('"In","SAKTHI CHAINS"')
  })
})
