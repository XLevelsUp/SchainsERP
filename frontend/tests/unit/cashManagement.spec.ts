import { describe, expect, it } from 'vitest'
import { cashRowTint, cashSignText, cashTotalText, cashUserLabel, dayMonth, hidePairState } from '@/lib/cashManagement'

// Cash Management as the legacy screen (2026-12-26).

describe('the Head / Users label', () => {
  it('reads "NAME (ROLE) ==> Ex(+) 79.00 : D 21-Dec", Bal(-) below zero', () => {
    expect(cashUserLabel({ name: 'NIHAA(RAMESH)', type: 'HEAD', hand_cash: '79.00', last_cash_txn_date: '2026-12-21 14:16:00' }))
      .toBe('NIHAA(RAMESH) (HEAD) ==> Ex(+) 79.00 : D 21-Dec')
    expect(cashUserLabel({ name: 'AYAN', type: 'SALARY', hand_cash: '-22072', last_cash_txn_date: '2026-12-09 18:08:00' }))
      .toBe('AYAN (SALARY) ==> Bal(-) 22,072.00 : D 09-Dec')
  })

  it('leaves the day off without a cash entry, and the balance off when withheld', () => {
    expect(cashUserLabel({ name: 'FSA', type: 'CUSTOMER', hand_cash: '0.00', last_cash_txn_date: null })).toBe('FSA (CUSTOMER) ==> Ex(+) 0.00 : D')
    expect(cashUserLabel({ name: 'FSA', type: 'CUSTOMER', hand_cash: undefined, last_cash_txn_date: null })).toBe('FSA (CUSTOMER)')
  })

  it('formats the pieces', () => {
    expect(dayMonth('2026-01-05')).toBe('05-Jan')
    expect(dayMonth('nonsense')).toBe('')
    expect(cashSignText('1234567.5')).toBe('Ex(+) 12,34,567.50')
    expect(cashSignText('')).toBeNull()
  })
})

describe('rows and totals', () => {
  it('tints EXPENSE pink and INCOME blue, the rest plain', () => {
    expect(cashRowTint('EXPENSE')).toBe('bg-outflow-50')
    expect(cashRowTint('INCOME')).toBe('bg-sky-50')
    expect(cashRowTint('CASH_TO_GOLD')).toBe('')
  })

  it('shows totals in Indian grouping, paise only when there are some', () => {
    expect(cashTotalText('131895.00')).toBe('1,31,895')
    expect(cashTotalText('1000.50')).toBe('1,000.50')
    expect(cashTotalText(null)).toBe('0')
  })
})

describe('the Hidden tick boxes', () => {
  const e = (txn_id: number, amount: string) => ({ txn_id, amount })

  it('is ready with one In and one Out entry of the same amount', () => {
    expect(hidePairState({ in: [e(906, '700.00')], out: [e(972, '700')] })).toEqual({ ready: true, inId: 906, outId: 972 })
  })

  it('says "Amount mismatched." for different amounts, nothing while fewer are ticked', () => {
    expect(hidePairState({ in: [e(1, '700')], out: [e(2, '300')] })).toEqual({ ready: false, message: 'Amount mismatched.' })
    expect(hidePairState({ in: [e(1, '700')], out: [] })).toEqual({ ready: false, message: null })
    expect(hidePairState({ in: [e(1, '700'), e(3, '700')], out: [e(2, '700')] }).ready).toBe(false)
  })
})
