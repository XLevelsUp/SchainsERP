import { arrangeFields } from './columnPrefs'
import { cashMethodLabel, cashTypeBadge } from './cashTxnTypes'
import { STOCK_IN_TAG } from './stockSource'
import type {
  OneDayActionCashRow,
  OneDayActionQuery,
  OneDayActionSectionName,
  OneDayActionStockRow,
} from '@/types'

// One Day Action (2026-11-25): the legacy screen's filters and its single
// Export, shared by the app and the admin console.

export const ONE_DAY_ACTION_PAGE_SIZE = 500

/** The legacy screen's filters. `head_id` is used by the admin console only. */
export interface OneDayActionFilterValues {
  head_id: number | null
  employee_id: number | null
  item_id: number | null
  type: 'IN' | 'OUT' | null
  given_by: number | null
  given_to: number | null
  role_id: number | null
  from_date: string
  to_date: string
}

export function oneDayActionQuery(
  filters: OneDayActionFilterValues,
  options: { withHead: boolean; section?: OneDayActionSectionName; pageNo?: number },
): OneDayActionQuery {
  const query: OneDayActionQuery = {
    from_date: filters.from_date || undefined,
    // Left out, the backend uses from_date: one day.
    to_date: filters.to_date || undefined,
    employee_id: filters.employee_id ?? undefined,
    item_id: filters.item_id ?? undefined,
    type: filters.type ?? undefined,
    given_by: filters.given_by ?? undefined,
    given_to: filters.given_to ?? undefined,
    role_id: filters.role_id ?? undefined,
    section: options.section,
    page_no: options.pageNo ?? 1,
    page_size: ONE_DAY_ACTION_PAGE_SIZE,
  }
  if (options.withHead && filters.head_id !== null) query.head_id = filters.head_id
  return query
}

function csvCell(value: unknown): string {
  return `"${String(value ?? '').replace(/"/g, '""')}"`
}

interface CsvField<R> {
  // The screen column the field belongs to; '' = in the file only.
  col: string
  header: string
  value: (row: R) => unknown
}

const STOCK_FIELDS: CsvField<OneDayActionStockRow>[] = [
  // Stock In entries are numbered separately (2026-12-10): "9 Stock In".
  { col: 'id', header: 'ID', value: (r) => (r.source === 'stock_in' ? `${r.id} ${STOCK_IN_TAG}` : r.id) },
  { col: 'added_at', header: 'Date', value: (r) => r.added_at },
  { col: 'stock_type', header: 'Flow', value: (r) => r.stock_type },
  { col: 'entry_type', header: 'Type', value: (r) => r.entry_type },
  { col: 'given_by', header: 'Given By', value: (r) => r.given_by },
  { col: 'given_by', header: 'Given To', value: (r) => r.given_to },
  { col: 'item_name', header: 'Item', value: (r) => r.item_name },
  { col: 'grams', header: 'Grams', value: (r) => r.grams },
  { col: 'touch', header: 'Touch', value: (r) => r.touch },
  { col: 'purity', header: 'Purity', value: (r) => r.purity },
  { col: 'waste_total', header: 'Wastage %', value: (r) => r.waste_total },
  { col: 'waste_total', header: 'Wastage Grams', value: (r) => r.waste_value },
  { col: 'remarks', header: 'Remarks', value: (r) => r.remarks },
  { col: '', header: 'Entered By (user id)', value: (r) => r.added_by },
]

const CASH_FIELDS: CsvField<OneDayActionCashRow>[] = [
  { col: 'id', header: 'ID', value: (r) => r.id },
  { col: 'added_at', header: 'Date', value: (r) => r.added_at },
  { col: 'type', header: 'Flow', value: (r) => r.flow },
  { col: 'type', header: 'Type', value: (r) => cashTypeBadge(r.type).label },
  { col: 'given_by', header: 'Given By', value: (r) => r.given_by },
  { col: 'given_by', header: 'Given To', value: (r) => r.given_to },
  { col: 'category_name', header: 'Category', value: (r) => r.category_name },
  { col: 'amount', header: 'Amount', value: (r) => r.amount },
  { col: 'payment_method', header: 'Method', value: (r) => cashMethodLabel(r.payment_method, r.bank_name) },
  { col: 'remarks', header: 'Remarks', value: (r) => r.remarks },
  { col: '', header: 'Entered By (user id)', value: (r) => r.added_by },
]

// The one-header file of the untouched tables, both sections in one grid.
const MERGED_HEADER = [
  'ID', 'Date', 'Flow', 'Type', 'Given By', 'Given To', 'Item', 'Category', 'Grams', 'Touch', 'Purity',
  'Wastage %', 'Wastage Grams', 'Amount', 'Method', 'Remarks', 'Entered By (user id)',
]

function section<R>(name: string, fields: CsvField<R>[], rows: R[], header: string[]): unknown[][] {
  return rows.map((row) => [name, ...header.map((h) => fields.find((f) => f.header === h)?.value(row) ?? '')])
}

/**
 * One file, both sections; the Section column says which (STOCK / CASH).
 * While both tables are as they come they share one header. Once either is
 * customised, each section gets its own header with its shown columns.
 */
export function oneDayActionCsv(
  stock: OneDayActionStockRow[],
  cash: OneDayActionCashRow[],
  keys: { stock?: string[] | null; cash?: string[] | null } = {},
): string {
  let lines: unknown[][]
  if (!keys.stock && !keys.cash) {
    lines = [
      ['Section', ...MERGED_HEADER],
      ...section('STOCK', STOCK_FIELDS, stock, MERGED_HEADER),
      ...section('CASH', CASH_FIELDS, cash, MERGED_HEADER),
    ]
  } else {
    const stockFields = arrangeFields(STOCK_FIELDS, keys.stock)
    const cashFields = arrangeFields(CASH_FIELDS, keys.cash)
    const stockHeader = stockFields.map((f) => f.header)
    const cashHeader = cashFields.map((f) => f.header)
    lines = [
      ['Section', ...stockHeader],
      ...section('STOCK', stockFields, stock, stockHeader),
      ['Section', ...cashHeader],
      ...section('CASH', cashFields, cash, cashHeader),
    ]
  }
  return lines.map((line) => line.map(csvCell).join(',')).join('\n')
}
