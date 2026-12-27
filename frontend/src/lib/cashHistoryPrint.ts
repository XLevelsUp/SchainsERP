import { cashTxnDetailsApi } from './cashTxnDetailsApi'
import { cashMethodLabel, cashTypeBadge } from './cashTxnTypes'
import { formatDateOnly, formatDateTime } from './date'
import type { CashTxnHistoryQuery, CashTxnHistoryRow, DataTableColumn } from '@/types'

/*
|--------------------------------------------------------------------------
| Cash Management's Print (agreed 2026-12-19)
|--------------------------------------------------------------------------
| The Print button above the Cash history prints every line matching the
| page's Head, User and From / To dates (all pages, not only the 10 shown):
| the Paid lines (Out history) first, then the Received lines (In history)
| starting on a new page, through the browser's print dialog ("Save as PDF").
| Each line has the table's shown columns (its Columns picker applies), and
| each section ends with its total. Stock history is not printed (agreed).
| Since 2026-12-26 the table has the legacy Given To / Given By columns, so
| the separate Paid To / Received From column is gone; the Hidden tick
| boxes aren't printed. Legacy's Print ignores Head and User; ours keeps
| them (agreed 2026-12-26).
|--------------------------------------------------------------------------
*/

export type CashHistoryDirection = 'out' | 'in'

/**
 * CashTxnHistoryTable's columns, same table key ('cash-history') and keys,
 * so the print reads the same Columns setup. Keep the two in step.
 */
export const CASH_HISTORY_COLUMNS: DataTableColumn<CashTxnHistoryRow>[] = [
  // The legacy order and headings (2026-12-26); the keys are the released ones
  // (saved column setups refer to them), plus given_to / given_by / remainder / hidden.
  { key: 'txn_id', label: 'ID', locked: true },
  { key: 'given_to' as keyof CashTxnHistoryRow, label: 'Given To' },
  { key: 'given_by' as keyof CashTxnHistoryRow, label: 'Given By' },
  { key: 'category', label: 'Category' },
  { key: 'payment_method', label: 'Source' },
  { key: 'amount', label: 'Cash', align: 'right' },
  { key: 'type', label: 'Type' },
  { key: 'remarks', label: 'Remarks' },
  { key: 'remainder', label: 'Remainders' },
  { key: 'added_at', label: 'Added At' },
  { key: 'hidden' as keyof CashTxnHistoryRow, label: 'Hidden', pinned: 'end' },
]

export const CASH_HISTORY_TABLE_KEY = 'cash-history'

export const SECTION_TITLES: Record<CashHistoryDirection, string> = {
  out: 'Paid',
  in: 'Received',
}

export interface CashPrintColumn {
  key: string
  label: string
  numeric: boolean
  text: (row: CashTxnHistoryRow) => string
}

const amountFormat = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

/** "1,87,944.00": Indian grouping, always paise, as on a statement. */
export function formatPrintAmount(value: string | number | null | undefined): string {
  const n = Number(value)
  return Number.isFinite(n) ? amountFormat.format(n) : '—'
}

const CELL_TEXT: Record<string, (row: CashTxnHistoryRow) => string> = {
  txn_id: (row) => String(row.txn_id),
  added_at: (row) => formatDateTime(row.added_at),
  type: (row) => cashTypeBadge(row.type).label,
  category: (row) => row.category?.category_name ?? '—',
  amount: (row) => formatPrintAmount(row.amount),
  payment_method: (row) => cashMethodLabel(row.payment_method, row.bank?.bank_name, row.amnt_transfer_from_head),
  remarks: (row) => row.remarks?.trim() || '—',
  given_to: (row) => row.given_to_user?.name || '—',
  given_by: (row) => row.given_by_user?.name || '—',
  remainder: (row) =>
    [row.remainder?.trim(), row.remainder_at ? formatDateOnly(row.remainder_at) : ''].filter(Boolean).join(' ') || '—',
}

/**
 * The printed columns: the table's shown columns in their order. Keys with
 * nothing to print (the Hidden tick boxes) are skipped. `direction` is kept
 * for the callers; the party is in the Given To / Given By columns now.
 */
export function cashPrintColumns(
  shown: readonly { key: string | number | symbol; label: string }[],
  _direction?: CashHistoryDirection,
): CashPrintColumn[] {
  return shown
    .filter((column) => String(column.key) in CELL_TEXT)
    .map((column) => {
      const key = String(column.key)
      return { key, label: column.label, numeric: key === 'amount', text: CELL_TEXT[key]! }
    })
}

/** The section's total, worked out in paise so no float drift creeps in. */
export function cashPrintTotal(rows: readonly CashTxnHistoryRow[]): number {
  const paise = rows.reduce((sum, row) => {
    const n = Number(row.amount)
    return Number.isFinite(n) ? sum + Math.round(n * 100) : sum
  }, 0)
  return paise / 100
}

/** "01-Dec-2026 to 19-Dec-2026", "From 01-Dec-2026", "Up to 19-Dec-2026" or "All dates". */
export function cashPrintDateRange(fromDate?: string, toDate?: string): string {
  if (fromDate && toDate) return `${formatDateOnly(fromDate)} to ${formatDateOnly(toDate)}`
  if (fromDate) return `From ${formatDateOnly(fromDate)}`
  if (toDate) return `Up to ${formatDateOnly(toDate)}`
  return 'All dates'
}

/** Lines fetched per request while collecting every page for the print. */
export const PRINT_PAGE_SIZE = 100

/** Every line of one history for the query (all pages), newest first as listed. */
export async function fetchAllCashHistory(
  direction: CashHistoryDirection,
  query: Omit<CashTxnHistoryQuery, 'page' | 'per_page'>,
): Promise<CashTxnHistoryRow[]> {
  const get = direction === 'in' ? cashTxnDetailsApi.getInHistory : cashTxnDetailsApi.getOutHistory
  const rows: CashTxnHistoryRow[] = []
  let page = 1
  let lastPage = 1
  do {
    const result = await get({ ...query, per_page: PRINT_PAGE_SIZE, page })
    rows.push(...result.data)
    lastPage = result.meta.last_page
    page += 1
  } while (page <= lastPage)
  return rows
}
