import { describe, expect, it } from 'vitest'
import { caretAfterDigits, dateTextOf, maskDateText, parseDateText } from '@/lib/dateText'

describe('maskDateText', () => {
  it('puts separators between digits only', () => {
    expect(maskDateText('1', 'date')).toBe('1')
    expect(maskDateText('14', 'date')).toBe('14')
    expect(maskDateText('141', 'date')).toBe('14-1')
    expect(maskDateText('14122026', 'date')).toBe('14-12-2026')
    expect(maskDateText('141220260802', 'datetime')).toBe('14-12-2026 08:02')
  })

  it('stops at the last part', () => {
    expect(maskDateText('1412202699', 'date')).toBe('14-12-2026')
  })

  it('pads a one-digit day, month, hour or minute closed by a separator', () => {
    expect(maskDateText('1-2-2026', 'date')).toBe('01-02-2026')
    expect(maskDateText('1/2/2026 8:5', 'datetime')).toBe('01-02-2026 08:5')
  })

  it('keeps already tidy text as it is (Backspace over a separator)', () => {
    expect(maskDateText('14-12-', 'date')).toBe('14-12')
    expect(maskDateText('14-12-2026 08:02', 'datetime')).toBe('14-12-2026 08:02')
  })

  it('turns a pasted year-first date round', () => {
    expect(maskDateText('2026-12-14', 'date')).toBe('14-12-2026')
    expect(maskDateText('2026-12-14T08:02', 'datetime')).toBe('14-12-2026 08:02')
  })
})

describe('parseDateText', () => {
  it('reads a whole, real date', () => {
    expect(parseDateText('14-12-2026', 'date')).toBe('2026-12-14')
    expect(parseDateText('29-02-2028', 'date')).toBe('2028-02-29')
    expect(parseDateText('14-12-2026 20:05', 'datetime')).toBe('2026-12-14T20:05')
  })

  it('refuses unfinished or impossible dates', () => {
    expect(parseDateText('14-12-202', 'date')).toBeNull()
    expect(parseDateText('31-02-2026', 'date')).toBeNull()
    expect(parseDateText('29-02-2026', 'date')).toBeNull()
    expect(parseDateText('14-13-2026', 'date')).toBeNull()
    expect(parseDateText('00-12-2026', 'date')).toBeNull()
    expect(parseDateText('14-12-2026 24:00', 'datetime')).toBeNull()
    expect(parseDateText('14-12-2026 23:60', 'datetime')).toBeNull()
    expect(parseDateText('14-12-2026', 'datetime')).toBeNull()
  })
})

describe('dateTextOf', () => {
  it('shows a bound value as dd-mm-yyyy', () => {
    expect(dateTextOf('2026-12-14', 'date')).toBe('14-12-2026')
    expect(dateTextOf('2026-12-14T08:02', 'datetime')).toBe('14-12-2026 08:02')
    expect(dateTextOf('2026-12-14T08:02:33', 'datetime')).toBe('14-12-2026 08:02')
    expect(dateTextOf('2026-12-14', 'datetime')).toBe('14-12-2026 00:00')
    expect(dateTextOf('', 'date')).toBe('')
    expect(dateTextOf(null, 'date')).toBe('')
  })

  it('round-trips with parseDateText', () => {
    expect(parseDateText(dateTextOf('2026-01-05', 'date'), 'date')).toBe('2026-01-05')
    expect(parseDateText(dateTextOf('2026-01-05T23:59', 'datetime'), 'datetime')).toBe('2026-01-05T23:59')
  })
})

describe('caretAfterDigits', () => {
  it('finds the place after the nth digit', () => {
    expect(caretAfterDigits('14-12-2026', 0)).toBe(0)
    expect(caretAfterDigits('14-12-2026', 2)).toBe(2)
    expect(caretAfterDigits('14-12-2026', 3)).toBe(4)
    expect(caretAfterDigits('14-12-2026', 99)).toBe(10)
  })
})
