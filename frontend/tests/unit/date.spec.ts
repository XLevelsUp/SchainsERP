import { describe, expect, it } from 'vitest'
import { formatDateOnly, formatDateTime, formatDateTimeOf, formatTimeOfDay, nowTimestamp } from '@/lib/date'

// The one date format (agreed 2026-12-11): "10-Dec-2026" and "10-Dec-2026 01:22 PM".

describe('formatDateTime', () => {
  it('writes the day, the month name, the year and a 12-hour time', () => {
    expect(formatDateTime('2026-12-10 13:22:05')).toBe('10-Dec-2026 01:22 PM')
    expect(formatDateTime('2026-12-10T09:05:00')).toBe('10-Dec-2026 09:05 AM')
  })

  it('has 12 AM at midnight and 12 PM at noon', () => {
    expect(formatDateTime('2026-01-01 00:00:00')).toBe('01-Jan-2026 12:00 AM')
    expect(formatDateTime('2026-01-01 12:30:00')).toBe('01-Jan-2026 12:30 PM')
  })

  it('shows a plain date without a time, and nothing as a dash', () => {
    expect(formatDateTime('2026-12-10')).toBe('10-Dec-2026')
    expect(formatDateTime(null)).toBe('—')
    expect(formatDateTime('')).toBe('—')
    expect(formatDateTime('not a date')).toBe('not a date')
  })
})

describe('formatDateOnly', () => {
  it('reads a plain date off the string, so no timezone moves the day', () => {
    expect(formatDateOnly('2026-12-10')).toBe('10-Dec-2026')
    expect(formatDateOnly('2026-03-01')).toBe('01-Mar-2026')
  })

  it('keeps only the day of a date-time', () => {
    expect(formatDateOnly('2026-12-10 23:59:00')).toBe('10-Dec-2026')
    expect(formatDateOnly(undefined)).toBe('—')
  })
})

describe('the other stamps', () => {
  it('writes a time of day on the 12-hour clock', () => {
    expect(formatTimeOfDay('18:40:05')).toBe('06:40 PM')
    expect(formatTimeOfDay('07:05')).toBe('07:05 AM')
    expect(formatTimeOfDay('')).toBe('—')
  })

  it('stamps prints in the same format', () => {
    expect(formatDateTimeOf(new Date(2026, 11, 10, 13, 22))).toBe('10-Dec-2026 01:22 PM')
    expect(nowTimestamp()).toMatch(/^\d{2}-[A-Z][a-z]{2}-\d{4} \d{2}:\d{2} [AP]M$/)
  })
})
