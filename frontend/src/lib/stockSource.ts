import type { StockSource } from '@/types'

/** A list key / selection key that stays unique across both stock tables. */
export function stockRowKey(source: StockSource | undefined, id: number): string {
  return `${source ?? 'stock'}-${id}`
}

/** The ID Wise route query for a row: stock_in rows add source=stock_in. */
export function idWiseQuery(id: number, source: StockSource | undefined): Record<string, string> {
  return source === 'stock_in' ? { stock_id: String(id), source } : { stock_id: String(id) }
}

/** Label shown next to a stock_in row's id, which has its own numbering. */
export const STOCK_IN_TAG = 'Stock In'
