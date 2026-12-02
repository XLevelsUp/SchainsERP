import type { LocationQueryValue } from 'vue-router'

// Reading a page's filters from its link (Closing Stock's ⓘ links, 2026-12-02):
// a value that isn't what's expected is ignored, so a hand-edited URL just
// opens the page as usual.

type QueryValue = LocationQueryValue | LocationQueryValue[] | undefined

function first(value: QueryValue): string | null {
  const v = Array.isArray(value) ? value[0] : value
  return typeof v === 'string' ? v : null
}

/** A positive whole number (an id), or null. */
export function queryId(value: QueryValue): number | null {
  const text = first(value)
  if (text === null || !/^\d+$/.test(text)) return null
  const n = Number(text)
  return n > 0 && Number.isSafeInteger(n) ? n : null
}

/** A real calendar date as YYYY-MM-DD (what a date input holds), or null. */
export function queryDate(value: QueryValue): string | null {
  const text = first(value)
  if (text === null || !/^\d{4}-\d{2}-\d{2}$/.test(text)) return null
  const [y, m, d] = text.split('-').map(Number)
  const date = new Date(Date.UTC(y, m - 1, d))
  return date.getUTCFullYear() === y && date.getUTCMonth() === m - 1 && date.getUTCDate() === d ? text : null
}

/** One of the allowed values, or null. */
export function queryOneOf<T extends string>(value: QueryValue, allowed: readonly T[]): T | null {
  const text = first(value)
  return text !== null && (allowed as readonly string[]).includes(text) ? (text as T) : null
}
