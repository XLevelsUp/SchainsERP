import { arrangeFields, type ColumnDef } from './columnPrefs'
import { api as appApi, type ApiClient, type ApiResponse } from './api'
import { specialPasswordHeaders } from './companyPassword'
import { todayDateInputValue } from './date'
import type {
  CustomerFitemEntry,
  CustomerFitemFigures,
  CustomerFitemQuery,
  CustomerFitemResult,
  CustomerFitemRow,
  CustomerFitemSide,
} from '@/types'

/*
| Customer FITEM (2026-12-10): the request, the filters, the columns and
| the CSVs, shared by the app (/stock/reports, heads only) and the console
| (/reports on its own client). Every load carries the special password.
*/

export interface CustomerFitemFilterValues {
  item_ids: number[]
  user_ids: number[]
  from_date: string
  to_date: string
}

/** The 1st of `today`'s month, as "YYYY-MM-DD". */
export function monthStart(today: string = todayDateInputValue()): string {
  return `${today.slice(0, 8)}01`
}

/** What the page opens with, as on the legacy screen: the month so far. */
export function defaultCustomerFitemFilters(): CustomerFitemFilterValues {
  const today = todayDateInputValue()
  return { item_ids: [], user_ids: [], from_date: monthStart(today), to_date: today }
}

export function customerFitemQuery(filters: CustomerFitemFilterValues): CustomerFitemQuery {
  const query: CustomerFitemQuery = {}
  if (filters.item_ids.length) query.item_ids = [...filters.item_ids]
  if (filters.user_ids.length) query.user_ids = [...filters.user_ids]
  if (filters.from_date) query.from_date = filters.from_date
  if (filters.to_date) query.to_date = filters.to_date
  return query
}

/** The query string; item_ids and user_ids go as user_ids[]=1&user_ids[]=2. */
export function customerFitemQueryString(query: CustomerFitemQuery): string {
  const qs = new URLSearchParams()
  for (const id of query.item_ids ?? []) qs.append('item_ids[]', String(id))
  for (const id of query.user_ids ?? []) qs.append('user_ids[]', String(id))
  if (query.from_date) qs.set('from_date', query.from_date)
  if (query.to_date) qs.set('to_date', query.to_date)
  const s = qs.toString()
  return s ? `?${s}` : ''
}

export function createCustomerFitemApi(client: ApiClient, prefix: string) {
  return {
    get: (query: CustomerFitemQuery, specialPassword: string) =>
      client
        .get<ApiResponse<CustomerFitemResult>>(
          `${prefix}/customer-fitem${customerFitemQueryString(query)}`,
          specialPasswordHeaders(specialPassword),
        )
        .then((r) => r.data),
  }
}

export const customerFitemApi = createCustomerFitemApi(appApi, '/stock/reports')

/** A person's entries on one side, newest first (the ⓘ dialog). */
export function entriesOf(result: CustomerFitemResult, side: CustomerFitemSide, userId: number): CustomerFitemEntry[] {
  return result.entries.filter((e) => e.side === side && e.user_id === userId)
}

/** The Out / In tables' columns (one setup for both). */
export const CUSTOMER_FITEM_COLUMNS: (ColumnDef & { key: keyof CustomerFitemRow | 'sno' | 'actions'; align: 'left' | 'right' })[] = [
  { key: 'sno', label: 'S.No.', align: 'right', pinned: 'start' },
  { key: 'name', label: 'Name', align: 'left', locked: true },
  { key: 'grams', label: 'Total Grams', align: 'right' },
  { key: 'purity', label: 'Total Purity', align: 'right' },
  { key: 'wastage', label: 'Total Wastage', align: 'right' },
  { key: 'entries', label: 'Entries', align: 'right' },
  { key: 'actions', label: 'Action', align: 'right', pinned: 'end' },
]

/** Which columns carry a total. */
export const CUSTOMER_FITEM_TOTALS = ['grams', 'purity', 'wastage'] as const

/** The Details view's columns (every entry). */
export const CUSTOMER_FITEM_ENTRY_COLUMNS: (ColumnDef & { key: keyof CustomerFitemEntry; align: 'left' | 'right' })[] = [
  { key: 'added_at', label: 'Date', align: 'left' },
  { key: 'side', label: 'Out / In', align: 'left' },
  { key: 'user_name', label: 'Name', align: 'left', locked: true },
  { key: 'item_name', label: 'Item', align: 'left' },
  { key: 'id', label: 'Stock ID', align: 'right' },
  { key: 'grams', label: 'Grams', align: 'right' },
  { key: 'touch', label: 'Touch', align: 'right' },
  { key: 'mtouch', label: 'MTouch', align: 'right' },
  { key: 'purity', label: 'Purity', align: 'right' },
  { key: 'wastage', label: 'Wastage', align: 'right' },
  { key: 'given_by', label: 'Given By', align: 'left' },
  { key: 'given_to', label: 'Given To', align: 'left' },
  { key: 'remarks', label: 'Remarks', align: 'left' },
]

function csvCell(value: unknown): string {
  return `"${String(value ?? '').replace(/"/g, '""')}"`
}

function csv(lines: unknown[][]): string {
  return lines.map((line) => line.map(csvCell).join(',')).join('\n')
}

const sideLabel = (side: CustomerFitemSide) => (side === 'out' ? 'Out' : 'In')

/**
 * The Out and In tables with a Side column, then OUT / IN / TOTAL as the
 * boxes show them (grams with wastage); a customised table's columns (`keys`).
 */
export function customerFitemCsv(result: CustomerFitemResult, keys?: string[] | null): string {
  const fields = arrangeFields(
    CUSTOMER_FITEM_COLUMNS.filter((c) => c.key !== 'actions').map((c) => ({ col: String(c.key), key: c.key, header: c.label })),
    keys,
  )
  const lines: unknown[][] = [['Side', ...fields.map((f) => f.header)]]
  for (const side of ['out', 'in'] as const) {
    result[side].rows.forEach((row, index) => {
      lines.push([sideLabel(side), ...fields.map((f) => (f.key === 'sno' ? index + 1 : row[f.key as keyof CustomerFitemRow]))])
    })
  }
  const totalLine = (label: string, figures: CustomerFitemFigures) => [
    label,
    ...fields.map((f, index) =>
      (CUSTOMER_FITEM_TOTALS as readonly string[]).includes(String(f.key))
        ? figures[f.key === 'grams' ? 'grams_with_wastage' : (f.key as 'purity' | 'wastage')]
        : index === 0
          ? 'Total'
          : '',
    ),
  ]
  lines.push(totalLine('OUT', result.out), totalLine('IN', result.in), totalLine('TOTAL', result.total))
  return csv(lines)
}

/** Every entry, as the Details view shows it; a customised table's columns (`keys`). */
export function customerFitemEntriesCsv(result: CustomerFitemResult, keys?: string[] | null): string {
  const fields = arrangeFields(
    CUSTOMER_FITEM_ENTRY_COLUMNS.map((c) => ({ col: String(c.key), key: c.key, header: c.label })),
    keys,
  )
  return csv([
    fields.map((f) => f.header),
    ...result.entries.map((e) => fields.map((f) => (f.key === 'side' ? sideLabel(e.side) : e[f.key]))),
  ])
}
