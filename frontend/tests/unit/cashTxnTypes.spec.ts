import { describe, expect, it } from 'vitest'
import { cashTypeBadge } from '@/lib/cashTxnTypes'

describe('cashTypeBadge', () => {
  const OUT = cashTypeBadge('EXPENSE').class
  const IN = cashTypeBadge('INCOME').class

  // Auto Entry is the head's own petty expense: only the head's cash moves,
  // so it's coloured as a Pay, like the Paid history it is listed in (2026-12-22).
  it('colours Auto Entry as money leaving the head', () => {
    expect(OUT).not.toBe(IN)
    expect(cashTypeBadge('AUTO_ENTRY')).toEqual({ label: 'Auto Entry', class: OUT })
  })

  it('keeps the Receive group coloured as money reaching the head', () => {
    for (const type of ['SALE_GOLD', 'CASH_TO_GOLD', 'IN_CASH_CONVERTER', 'SALARY']) {
      expect(cashTypeBadge(type).class).toBe(IN)
    }
  })

  it('shows an unknown type as itself', () => {
    expect(cashTypeBadge('ZZ_NEW').label).toBe('ZZ_NEW')
  })
})
