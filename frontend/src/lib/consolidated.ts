import { companyReportTitle } from './companyName'
import { formatDateOnly, formatDateTime } from './date'
import type { ConsolidatedQuery, ConsolidatedResult, ConsolidatedRow, ConsolidatedTotals, DataTableColumn, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| Consolidated Reports, as the legacy screen (agreed 2026-12-22)
|--------------------------------------------------------------------------
| Four filters (Users, Items, From Date, To Date) and four buttons:
|  - Nihaa Customer Report: every entry on one list, oldest first, OUT in
|    black and IN in red, with the party's OB / CB.
|  - Customer Report: the same entries, OUT on the left and IN on the right.
|  - Print / Export: the Out and In tables on screen, with their totals.
| All four cover every entry matching the filters, not only the loaded
| ones. The PDFs come from the browser's print dialog ("Save as PDF").
| Gold entries only (agreed), so the headings are Grams / Touch / Wastage /
| Purity, without the legacy "/Category", "/Source"... (2026-12-31).
|--------------------------------------------------------------------------
*/

export type ConsolidatedFilters = Omit<ConsolidatedQuery, 'page_size' | 'page_no_out' | 'page_no_in'>

/** A row on screen: its number in the list, and the receipt button's cell. */
export type ConsolidatedListRow = ConsolidatedRow & { sno: number; print: null }

export const CONSOLIDATED_TABLE_KEY = 'consolidated'

// Fits 9999.999, the largest figure expected in an entry, and its minus sign.
const FIGURE_WIDTH = '4rem'

// Column keys are saved in users' column setups: never rename one.
export const CONSOLIDATED_COLUMNS: DataTableColumn<ConsolidatedListRow>[] = [
  { key: 'print', label: 'Print', pinned: 'start' },
  { key: 'sno', label: 'Sno.', pinned: 'start' },
  { key: 'stock_id', label: 'ID', locked: true },
  { key: 'given_by_name', label: 'Given By' },
  { key: 'item_name', label: 'Item Name' },
  { key: 'given_to_name', label: 'Given To' },
  { key: 'no_of_pcs', label: 'Pcs', align: 'right' },
  { key: 'grams', label: 'Grams', align: 'right', narrow: FIGURE_WIDTH },
  { key: 'touch', label: 'Touch', align: 'right', narrow: FIGURE_WIDTH },
  { key: 'waste_value', label: 'Wastage', align: 'right', narrow: FIGURE_WIDTH },
  { key: 'purity', label: 'Purity', align: 'right', narrow: FIGURE_WIDTH },
  { key: 'ob_purity', label: 'Opening Balance', align: 'right', narrow: FIGURE_WIDTH },
  { key: 'cb_purity', label: 'Closing Balance', align: 'right', narrow: FIGURE_WIDTH },
  { key: 'remarks', label: 'Remarks' },
  { key: 'added_at', label: 'Added At' },
]

/** Up to 3 decimals, no trailing zeros, no grouping: 250.0100 → "250.01". */
export function figure(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') return ''
  const n = Number(value)
  if (!Number.isFinite(n)) return String(value)
  // + 0 turns a rounded -0 into 0.
  return String(Number(n.toFixed(3)) + 0)
}

/** TOTAL = OUT − IN (legacy: 0 − 300.26 = −300.26). */
export function netTotals(out: ConsolidatedTotals, into: ConsolidatedTotals): ConsolidatedTotals {
  const net = (key: keyof ConsolidatedTotals) => Number((out[key] - into[key]).toFixed(3)) + 0
  return { grams: net('grams'), purity: net('purity'), wastage: net('wastage') }
}

/** The Users dropdown's text: "ANNAPOORANI(INVEST, 9943766646) ==> P = -300.01". */
export function consolidatedUserLabel(user: UserDetailListItem): string {
  const who = `${user.name}(${[user.type, user.phone_number].filter(Boolean).join(', ')})`
  // Balances come only for heads (and one's own row).
  const [unit, balance] = user.category_name === 'GRAMS' ? ['G', user.gm] : ['P', user.purity]
  return balance === undefined ? who : `${who} ==> ${unit} = ${figure(balance)}`
}

/** One cell as text, for the prints and the file. */
export function cellText(row: ConsolidatedListRow, key: string): string {
  switch (key) {
    case 'print':
      return ''
    case 'added_at':
      return formatDateTime(row.added_at)
    case 'item_name':
      return row.item_remarks ? `${row.item_name ?? ''} (${row.item_remarks})` : (row.item_name ?? '')
    case 'no_of_pcs':
    case 'grams':
    case 'touch':
    case 'waste_value':
    case 'purity':
    case 'ob_purity':
    case 'cb_purity':
      return figure(row[key])
    default:
      return String(row[key as keyof ConsolidatedListRow] ?? '')
  }
}

export function numbered(rows: readonly ConsolidatedRow[]): ConsolidatedListRow[] {
  return rows.map((row, index) => ({ ...row, sno: index + 1, print: null }))
}

/** One head's full result (the console has one per head; the app one, unnamed). */
export interface ConsolidatedSectionData {
  headName: string | null
  out: ConsolidatedRow[]
  in: ConsolidatedRow[]
  summary: { out: ConsolidatedTotals; in: ConsolidatedTotals }
}

export const FULL_PAGE_SIZE = 1000

/** Every entry of both sides for the filters, whatever is loaded on screen. */
export async function fetchAllConsolidated(
  fetch: (query: ConsolidatedQuery) => Promise<ConsolidatedResult>,
  filters: ConsolidatedFilters,
  headName: string | null,
): Promise<ConsolidatedSectionData> {
  const out: ConsolidatedRow[] = []
  const into: ConsolidatedRow[] = []
  for (let page = 1; ; page++) {
    const result = await fetch({ ...filters, page_size: FULL_PAGE_SIZE, page_no_out: page, page_no_in: page })
    out.push(...result.out_details.records)
    into.push(...result.in_details.records)
    const got = Math.max(result.out_details.records.length, result.in_details.records.length)
    if (got < FULL_PAGE_SIZE) return { headName, out, in: into, summary: result.summary }
  }
}

export interface DirectedRow {
  direction: 'out' | 'in'
  row: ConsolidatedRow
}

/** Both sides in one list, oldest first (as entered within the same second). */
export function chronological(section: Pick<ConsolidatedSectionData, 'out' | 'in'>): DirectedRow[] {
  const time = (row: ConsolidatedRow) => new Date(row.added_at).getTime()
  return [
    ...section.out.map((row) => ({ direction: 'out' as const, row })),
    ...section.in.map((row) => ({ direction: 'in' as const, row })),
  ].sort((a, b) =>
    time(a.row) - time(b.row)
    || a.row.source.localeCompare(b.row.source)
    || a.row.stock_id - b.row.stock_id)
}

function csvLine(cells: unknown[]): string {
  return cells.map((cell) => `"${String(cell ?? '').replace(/"/g, '""')}"`).join(',')
}

/**
 * The Export file, laid out as the legacy one: the dates, the Out entries,
 * the In entries, then OUT / TOTAL / IN. `columns` are the shown columns.
 */
export function consolidatedCsv(
  sections: readonly ConsolidatedSectionData[],
  columns: readonly { key: PropertyKey; label: string }[],
  meta: { fromDate?: string; toDate?: string; exportedOn: string },
): string {
  const shown = columns.filter((column) => column.key !== 'print')
  const lines = [
    csvLine([
      'From Date:', meta.fromDate ? formatDateOnly(meta.fromDate) : '',
      'To Date:', meta.toDate ? formatDateOnly(meta.toDate) : '',
      'Exported On:', meta.exportedOn,
    ]),
  ]
  for (const section of sections) {
    if (section.headName) lines.push('', csvLine([section.headName]))
    for (const [title, rows] of [['Out', section.out], ['In', section.in]] as const) {
      lines.push(csvLine([title]), csvLine(shown.map((column) => column.label)))
      for (const row of numbered(rows)) lines.push(csvLine(shown.map((column) => cellText(row, String(column.key)))))
    }
    const { out, in: into } = section.summary
    for (const [title, totals] of [['OUT', out], ['TOTAL', netTotals(out, into)], ['IN', into]] as const) {
      lines.push(csvLine([title, 'Grams :', figure(totals.grams), 'Purity :', figure(totals.purity), 'Wastage :', figure(totals.wastage)]))
    }
  }
  return lines.join('\n')
}

/** A print's heading and suggested file name; the first is named after the company. */
export function consolidatedTitle(kind: 'nihaa' | 'customer' | 'screen', companyName: string): string {
  if (kind === 'nihaa') return companyReportTitle(companyName)
  return kind === 'customer' ? 'Customer Report' : 'Consolidated Reports'
}
