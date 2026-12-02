import { api as appApi, type ApiClient, type ApiResponse } from './api'
import { specialPasswordHeaders } from './companyPassword'
import { todayDateInputValue } from './date'
import type { CompleteHistoryQuery, CompleteHistoryResult } from '@/types'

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

const CSV_HEADER = [
  'Complete ID', 'User Name', 'From Stock Id', 'To Stock Id', 'Closing Grams', 'Closing Purity',
  'Rate', 'Hallmark', 'Amount', 'Added By', 'Added At',
]

/** The rows as shown, then the totals. */
export function completeHistoryCsv(result: CompleteHistoryResult): string {
  const lines = result.records.map((r) => [
    r.complete_id, r.user_name, r.from_stock_id, r.to_stock_id, r.closing_grams, r.closing_purity,
    r.rate, r.hallmark, r.amount, r.added_by_name, r.added_at,
  ])
  const total = ['TOTAL', '', '', '', result.totals.grams, result.totals.purity, '', '', result.totals.amount, '', '']
  return [CSV_HEADER, ...lines, total].map((line) => line.map(csvCell).join(',')).join('\n')
}
