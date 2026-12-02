import { describe, expect, it } from 'vitest'
import {
  answerFormula,
  comparisonFormula,
  comparisonLabel,
  gold,
  headWiseCsv,
  itemSettingError,
  money,
  nil,
  perGramPriceError,
  roleCashCsv,
  roleGoldCsv,
  totalFormula,
} from '@/lib/closingStock'
import { queryDate, queryId, queryOneOf } from '@/lib/routeQuery'
import type { ClosingStockResult } from '@/types'

// Closing Stock (2026-12-02): the legacy screen's figure wording and the CSVs.

const pending = { purity: '0.000', grams: '0.000', pending: true }

const result = (overrides: Partial<ClosingStockResult> = {}): ClosingStockResult => ({
  date: '2026-12-02',
  per_gram_price: '13000.00',
  closing: {
    daily_wastage: { ...pending, purity: '0.085', grams: '3.210' },
    daily_gold_wastage: pending,
    per_day_expense: '100.00',
    per_day_salary: '7531.00',
    stone_stock: pending,
    gms_stone_out: pending,
    complete_history_purity: '0.000',
    cash_purity: '0.587',
    total: '0.587',
    answer_terms: ['0.085', '0.000', '0.000', '0.000', '0.000'],
    answer_wastage: '0.085',
    answer: '-0.502',
    prev_day_stock: '48.322',
    prev_day_stock_pending: true,
    closing_stock: '47.820',
  },
  comparison: { role_cash: '7.531', role_gold: '40.908', actual: '48.439', difference: '0.619', status: 'excess' },
  head_wise: {
    items: [
      { item_id: 1, item_name: 'METAL', touch: '100.000', total: '99.480', answer: '99.480' },
      { item_id: 2, item_name: 'FITEM(75%)', touch: null, total: null, answer: null },
    ],
    heads: [{ user_id: 7, name: 'NIHAA(RAMESH)', cells: [{ item_id: 1, grams: '0.916' }, { item_id: 2, grams: null }], total: '0.916' }],
    grand_total: '99.480',
  },
  role_cash: {
    rows: [
      { key: 'BANK', role_id: null, label: 'BANK', total: '0.00' },
      { key: 'ROLE_3', role_id: 3, label: 'HEAD', total: '63735.00' },
      { key: 'ROLE_9', role_id: 9, label: 'CHIT', total: null },
    ],
    total: '97905.03',
    answer: '7.531',
  },
  role_gold: { rows: [{ role_id: 3, label: 'HEAD', total: '372.713' }, { role_id: 9, label: 'CHIT', total: null }], total: '48.518' },
  ...overrides,
})

describe('the figures', () => {
  it('shows gold to 3 decimals and money to 2, trailing zeros dropped, -0 kept', () => {
    expect(gold('47.820')).toBe('47.82')
    expect(gold('-0.000')).toBe('-0')
    expect(gold(null)).toBe('0')
    expect(money('13000.00')).toBe('13000')
    expect(money('40807.03')).toBe('40807.03')
    expect(nil(null)).toBe('NIL')
    expect(nil('0.000')).toBe('0')
    expect(nil('63735.00', 2)).toBe('63735')
  })

  it('writes the Total and Answer workings like the legacy screen', () => {
    expect(totalFormula(result())).toBe('((100+7531) / 13000) => 0.587 + 0.000 = 0.587')
    expect(answerFormula(result())).toBe('((0.085 + 0 + 0 + 0 + 0)) => 0.085 ==> (0.085 - 0.587) = -0.502')
    expect(comparisonFormula(result())).toBe('Answer(7.531+40.908 = 48.439 => 48.439 - 47.82)')
    expect(comparisonLabel('excess')).toBe('Inhand Excess')
    expect(comparisonLabel('shortage')).toBe('Shortage')
    expect(comparisonLabel(null)).toBe('')
  })

  it('has no working without a Per Gram Price', () => {
    const r = result({ per_gram_price: null })
    r.closing = { ...r.closing, cash_purity: null, total: null, answer: null, closing_stock: null }
    r.comparison = { ...r.comparison, role_cash: null, actual: null, difference: null, status: null }
    expect(totalFormula(r)).toBeNull()
    expect(answerFormula(r)).toBeNull()
    expect(comparisonFormula(r)).toBeNull()
  })
})

describe('the exports', () => {
  it('Head Wise: heads, then Total, Touch, Answer and Grand Total, NIL where nothing', () => {
    expect(headWiseCsv(result()).split('\n')).toEqual([
      '"Heads","METAL","FITEM(75%)","Total"',
      '"NIHAA(RAMESH)","0.916","NIL","0.916"',
      '"Total","99.480","NIL",""',
      '"Touch","100.000","NOT SET",""',
      '"Answer","99.480","NIL",""',
      '"Grand Total","99.480"',
    ])
  })

  it('Role Wise Cash and Gold, with their totals', () => {
    expect(roleCashCsv(result()).split('\n')).toEqual([
      '"Roles","Cash Total"',
      '"BANK","0.00"',
      '"HEAD","63735.00"',
      '"CHIT","NIL"',
      '"Total","97905.03"',
      '"Answer (97905.03/13000)","7.531"',
    ])
    expect(roleGoldCsv(result()).split('\n')).toEqual(['"Roles","Gold Total"', '"HEAD","372.713"', '"CHIT","NIL"', '"Total","48.518"'])
  })
})

describe('the settings inputs', () => {
  it('Item Settings: empty (not set) or 0 to 100 with up to 3 decimals', () => {
    expect(itemSettingError('')).toBe('')
    expect(itemSettingError('0.001')).toBe('')
    expect(itemSettingError('100')).toBe('')
    expect(itemSettingError('100.5')).not.toBe('')
    expect(itemSettingError('-1')).not.toBe('')
    expect(itemSettingError('1.2345')).not.toBe('')
    expect(itemSettingError('abc')).not.toBe('')
  })

  it('Per Gram Price: required, more than 0, up to 2 decimals', () => {
    expect(perGramPriceError('13000')).toBe('')
    expect(perGramPriceError('12500.50')).toBe('')
    expect(perGramPriceError('')).not.toBe('')
    expect(perGramPriceError('0')).not.toBe('')
    expect(perGramPriceError('1.234')).not.toBe('')
  })
})

describe('the ⓘ links open their page filtered (2026-12-02)', () => {
  it('reads ids, dates and allowed values from the query, ignoring anything else', () => {
    expect(queryId('5')).toBe(5)
    expect(queryId(['7', '8'])).toBe(7)
    expect(queryId('0')).toBeNull()
    expect(queryId('5x')).toBeNull()
    expect(queryId(undefined)).toBeNull()
    expect(queryDate('2026-12-02')).toBe('2026-12-02')
    expect(queryDate('2026-02-30')).toBeNull()
    expect(queryDate('02-12-2026')).toBeNull()
    expect(queryOneOf('EXPENSE', ['EXPENSE', 'INCOME'] as const)).toBe('EXPENSE')
    expect(queryOneOf('expense', ['EXPENSE'] as const)).toBeNull()
  })
})
