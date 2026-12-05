import { api as appApi, type ApiClient, type ApiResponse } from './api'
import { formatBalance } from './rolesHistory'
import type { WastageKind, WastageReportQuery, WastageReportResult, WastageRow, Item } from '@/types'

// The Wastage Report and the Gold Wastage Report (2026-12-03): the request,
// the item split and the CSV, shared by the app (/stock/reports, heads only)
// and the console (/reports on its own client).

const PATHS: Record<WastageKind, string> = { fitem: 'wastage', gold: 'gold-wastage' }

export function wastageQueryString(query: WastageReportQuery): string {
  const params = new URLSearchParams()
  if (query.item_id) params.set('item_id', String(query.item_id))
  if (query.from_date) params.set('from_date', query.from_date)
  if (query.to_date) params.set('to_date', query.to_date)
  const text = params.toString()
  return text ? `?${text}` : ''
}

export function createWastageReportApi(client: ApiClient, prefix: string) {
  return {
    get: (kind: WastageKind, query: WastageReportQuery) =>
      client
        .get<ApiResponse<WastageReportResult>>(`${prefix}/${PATHS[kind]}${wastageQueryString(query)}`)
        .then((r) => r.data),
  }
}

export const wastageReportApi = createWastageReportApi(appApi, '/stock/reports')

export const WASTAGE_TITLES: Record<WastageKind, string> = {
  fitem: 'Wastage Report',
  gold: 'Gold Wastage Report',
}

/** The page's path in a login ('' = app, '/admin' = console). */
export function wastagePath(kind: WastageKind, base = ''): string {
  return `${base}/${PATHS[kind]}-report`
}

/** The items each report covers: FITEM items on the Wastage Report, the rest on the Gold one. Orders No order kept. */
export function wastageItems(kind: WastageKind, items: Item[]): Item[] {
  return items.filter((i) => (kind === 'fitem' ? i.is_need_fitem_shown : !i.is_need_fitem_shown))
}

/** The Gold Wastage page opens on the GOLD item, as the legacy screen does. */
export function defaultWastageItemId(kind: WastageKind, items: Item[]): number | null {
  if (kind !== 'gold') return null
  return items.find((i) => i.item_name.trim().toUpperCase() === 'GOLD')?.item_id ?? null
}

/** A figure up to 3 decimals ("0" when zero). */
export function wastageFigure(value: string | null | undefined): string {
  return formatBalance(value, 3) || '0'
}

function csvCell(value: unknown): string {
  return `"${String(value ?? '').replace(/"/g, '""')}"`
}

/** One file: OUT rows, IN rows (Side column), then OUT / IN / TOTAL. */
export function wastageCsv(result: WastageReportResult): string {
  const header = [
    'Side', 'ID', 'Item', 'Grams', 'Touch', 'MTouch', 'Purity', 'Wastage', 'Wastage Purity', 'Given By', 'Given To', 'Remarks', 'Added At',
  ]
  const line = (side: string, r: WastageRow) => [
    side, r.source === 'stock_in' ? `IN-${r.id}` : r.id, r.item_name, r.grams, r.touch, r.mtouch ?? '', r.purity, r.wastage,
    r.wastage_purity, r.given_by, r.given_to, r.remarks ?? '', r.added_at ?? '',
  ]
  const totals = (label: string, t: { grams: string; purity: string; wastage: string; wastage_purity: string }) => [
    label, '', '', t.grams, '', '', t.purity, t.wastage, t.wastage_purity,
  ]
  return [
    header,
    ...result.out.rows.map((r) => line('OUT', r)),
    ...result.in.rows.map((r) => line('IN', r)),
    totals('OUT TOTAL', result.out),
    totals('IN TOTAL', result.in),
    totals('TOTAL', result.total),
  ]
    .map((cells) => cells.map(csvCell).join(','))
    .join('\n')
}
