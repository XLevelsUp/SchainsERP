import { describe, expect, it } from 'vitest'
import { balanceChange, changeTone, formatChange } from '@/lib/balanceChange'

describe('balance change row', () => {
  it('is CB − OB, rounded to 3 decimals, never −0', () => {
    expect(balanceChange(100000, 95000)).toBe(-5000)
    expect(balanceChange(0.1, 0.4)).toBe(0.3)
    expect(balanceChange(50.2, 47.9)).toBe(-2.3)
    expect(balanceChange(1.0004, 1.0001)).toBe(0)
    expect(Object.is(balanceChange(5, 5), 0)).toBe(true)
  })

  it('is null while either side cannot be shown', () => {
    expect(balanceChange(100, null)).toBeNull()
    expect(balanceChange(undefined, 100)).toBeNull()
    expect(balanceChange(Number.NaN, 100)).toBeNull()
  })

  it('reads with a sign, 0 or "—"', () => {
    expect(formatChange(5000)).toBe('+' + (5000).toLocaleString())
    expect(formatChange(-5000)).toBe('−' + (5000).toLocaleString())
    expect(formatChange(0)).toBe('0')
    expect(formatChange(null)).toBe('—')
  })

  it('is green up, red down, neutral otherwise', () => {
    expect(changeTone(1)).toBe('up')
    expect(changeTone(-1)).toBe('down')
    expect(changeTone(0)).toBe('none')
    expect(changeTone(null)).toBe('none')
  })
})
