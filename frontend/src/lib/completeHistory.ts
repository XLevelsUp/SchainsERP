import { arrangeFields, type ColumnDef } from './columnPrefs'
import { api as appApi, type ApiClient, type ApiResponse } from './api'
import { specialPasswordHeaders } from './companyPassword'
import { todayDateInputValue } from './date'
import type { CompleteHistoryQuery, CompleteHistoryResult, CompleteHistoryRow } from '@/types'

// The Completed History Report (2026-12-02): the request, the filters and
// the CSV, shared by the app (/stock/reports, heads only) and the console
// (/reports on its own client). Every load carries the special password.

export interface CompleteHistoryFilterValues {
  user_id: number | null
  from_date: string
  to_date: string
}

/** What the page opens with, as on the legacy screen: From empty, To today. */
export function defaultCompleteHistoryFilters(): CompleteHistoryFilterValues {
  return { user_id: null, from_date: '', to_date: todayDateInputValue() }
}

export function completeHistoryQuery(filters: CompleteHistoryFilterValues): CompleteHistoryQuery {
  const query: CompleteHistoryQuery = {}
  if (filters.user_id !== null) query.user_id = filters.user_id
  if (filters.from_date) query.from_date = filters.from_date
  if (filters.to_date) query.to_date = filters.to_date
  return query
}

function buildQuery(params: CompleteHistoryQuery): string {
  const qs = new URLSearchParams()
  for (const [key, value] of Object.entries(params)) {
    if (value !== undefined && value !== null && value !== '') qs.set(key, String(value))
  }
  const s = qs.toString()
  return s ? `?${s}` : ''
}

export function createCompleteHistoryApi(client: ApiClient, prefix: string) {
  return {
    get: (query: CompleteHistoryQuery, specialPassword: string) =>
      client
        .get<ApiResponse<CompleteHistoryResult>>(
          `${prefix}/complete-history${buildQuery(query)}`,
          specialPasswordHeaders(specialPassword),
        )
        .then((r) => r.data),
  }
}

export const completeHistoryApi = createCompleteHistoryApi(appApi, '/stock/reports')

function csvCell(value: unknown): string {
  return `"${String(value ?? '').replace(/"/g, '""')}"`
}

/** The report's columns, on screen and in the file. */
export const COMPLETE_HISTORY_COLUMNS: (ColumnDef & { key: keyof CompleteHistoryRow; align: 'left' | 'right' })[] = [
  { key: 'complete_id', label: 'Complete ID', align: 'right', locked: true },
  { key: 'user_name', label: 'User Name', align: 'left' },
  { key: 'from_stock_id', label: 'From Stock Id', align: 'right' },
  { key: 'to_stock_id', label: 'To Stock Id', align: 'right' },
  { key: 'closing_grams', label: 'Closing Grams', align: 'right' },
  { key: 'closing_purity', label: 'Closing Purity', align: 'right' },
  { key: 'rate', label: 'Rate', align: 'right' },
  { key: 'hallmark', label: 'Hallmark', align: 'right' },
  { key: 'amount', label: 'Amount', align: 'right' },
  { key: 'added_by_name', label: 'Added By', align: 'left' },
  { key: 'added_at', label: 'Added At', align: 'left' },
]

/** Which total a column carries, if any. */
export const COMPLETE_HISTORY_TOTALS: Partial<Record<keyof CompleteHistoryRow, 'grams' | 'purity' | 'amount'>> = {
  closing_grams: 'grams',
  closing_purity: 'purity',
  amount: 'amount',
}

/** The rows as shown, then the totals; a customised table's columns (`keys`). */
export function completeHistoryCsv(result: CompleteHistoryResult, keys?: string[] | null): string {
  const fields = arrangeFields(
    COMPLETE_HISTORY_COLUMNS.map((c) => ({ col: String(c.key), key: c.key, header: c.label })),
    keys,
  )
  const total = fields.map((f) => {
    if (f.key === 'complete_id') return 'TOTAL'
    const figure = COMPLETE_HISTORY_TOTALS[f.key]
    return figure ? result.totals[figure] : ''
  })
  return [
    fields.map((f) => f.header),
    ...result.records.map((r) => fields.map((f) => r[f.key])),
    total,
  ]
    .map((line) => line.map(csvCell).join(','))
    .join('\n')
}
