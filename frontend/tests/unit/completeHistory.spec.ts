import { describe, expect, it } from 'vitest'
import { completeHistoryCsv, completeHistoryQuery, defaultCompleteHistoryFilters } from '@/lib/completeHistory'
import { todayDateInputValue } from '@/lib/date'
import type { CompleteHistoryResult } from '@/types'

// The Completed History Report (2026-12-02): the filters and the export.

describe('the Completed History filters', () => {
  it('open like the legacy screen: every user, From empty, To today', () => {
    expect(defaultCompleteHistoryFilters()).toEqual({ user_id: null, from_date: '', to_date: todayDateInputValue() })
  })

  it('send only what is filled in', () => {
    expect(completeHistoryQuery({ user_id: null, from_date: '', to_date: '' })).toEqual({})
    expect(completeHistoryQuery({ user_id: 7, from_date: '2026-06-01', to_date: '2026-12-02' })).toEqual({
      user_id: 7,
      from_date: '2026-06-01',
      to_date: '2026-12-02',
    })
  })
})

describe('the Completed History export', () => {
  it('lists the rows as shown, then the totals', () => {
    const result: CompleteHistoryResult = {
      records: [
        {
          complete_id: 11, user_id: 7, user_name: 'CASTING', from_stock_id: 4202, to_stock_id: 4740,
          closing_grams: '2.140', closing_purity: '1.831', rate: '0.00', hallmark: '0.000', amount: '0.000',
          added_by: 3, added_by_name: 'NIHAA(RAMESH)', added_at: '2026-11-06 15:01:00',
        },
      ],
      count: 1,
      totals: { grams: '2.140', purity: '1.831', amount: '0.000' },
    }
    const lines = completeHistoryCsv(result).split('\n')
    expect(lines[0]).toBe(
      '"Complete ID","User Name","From Stock Id","To Stock Id","Closing Grams","Closing Purity","Rate","Hallmark","Amount","Added By","Added At"',
    )
    expect(lines[1]).toBe(
      '"11","CASTING","4202","4740","2.140","1.831","0.00","0.000","0.000","NIHAA(RAMESH)","2026-11-06 15:01:00"',
    )
    expect(lines[2]).toBe('"TOTAL","","","","2.140","1.831","","","0.000","",""')
  })
})
