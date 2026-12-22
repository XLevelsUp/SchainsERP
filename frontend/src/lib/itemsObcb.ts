import { formatDateOnly, formatDateTime } from './date'
import { categoryShowsGrams, categoryShowsPurity } from './userCategory'
import type { DataTableColumn, ItemsObcbQuery, ItemsObcbResult, ItemsObcbRow, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| Items OB & CB, as the legacy screen (agreed 2026-12-22)
|--------------------------------------------------------------------------
| Read off the live legacy site, read-only. Four filters (User, Item, From
| Date, To Date) that reload the table as they change; the legacy columns
| and labels; a Total row (Grams, Purity) over the LOADED rows, as the
| legacy screen adds them (agreed), above and below the table; OUT rows
| amber, IN rows green, italic when an entry moves one item into another
| ("GOLD => METAL"), and a red line above each group of entries saved in
| the same second. Print uses the browser's print dialog (every matching
| row); Export stays the server CSV of every matching row.
|--------------------------------------------------------------------------
*/

export type ItemsObcbFilters = Omit<ItemsObcbQuery, 'page_no' | 'page_size' | 'columns'>

/** A row on screen, with its number in the list. */
export type ItemsObcbListRow = ItemsObcbRow & { sno: number }

export const ITEMS_OBCB_TABLE_KEY = 'items-obcb'

// Column keys are saved in users' column setups: never rename one. Keys from
// before 2026-12-22 are kept (`given_by_name` was "Given By / Given To").
export const ITEMS_OBCB_COLUMNS: DataTableColumn<ItemsObcbListRow>[] = [
  { key: 'sno', label: 'Sno.', pinned: 'start' },
  { key: 'stock_id', label: 'ID', locked: true },
  { key: 'added_at', label: 'Added At' },
  { key: 'given_by_name', label: 'Given By' },
  { key: 'given_to_name', label: 'Give To' },
  { key: 'stock_type', label: 'Type' },
  { key: 'entry_type', label: 'Entry Type' },
  { key: 'item_name', label: 'Item' },
  { key: 'grams', label: 'Grams', align: 'right' },
  { key: 'touch', label: 'Touch', align: 'right' },
  { key: 'purity', label: 'Purity', align: 'right' },
  { key: 'ob_grams', label: 'OB Grams', align: 'right' },
  { key: 'cb_grams', label: 'CB Grams', align: 'right' },
  { key: 'ob_purity', label: 'OB Purity', align: 'right' },
  { key: 'cb_purity', label: 'CB Purity', align: 'right' },
  // Not on the legacy screen: offered in Columns, hidden until switched on.
  { key: 'remarks', label: 'Remarks', startsHidden: true },
]

/** The columns that carry a figure in the Total row. */
export const ITEMS_OBCB_TOTAL_KEYS = ['grams', 'purity'] as const

/** Up to 4 decimals, no trailing zeros, no grouping: 13.3880 → "13.388". */
export function obcbFigure(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') return ''
  const n = Number(value)
  if (!Number.isFinite(n)) return String(value)
  // + 0 turns a rounded -0 into 0.
  return String(Number(n.toFixed(4)) + 0)
}

/** Conversions keep one item per row; any other entry with a second item reads "GOLD => METAL". */
export function movesItem(row: Pick<ItemsObcbRow, 'to_item_name' | 'type'>): boolean {
  return !!row.to_item_name && row.type !== 'ITEMCHANGE' && row.type !== 'ITEMCONVERSION'
}

export function itemText(row: Pick<ItemsObcbRow, 'item_name' | 'to_item_name' | 'type'>): string {
  return movesItem(row) ? `${row.item_name} => ${row.to_item_name}` : row.item_name
}

/** Row tint: OUT amber, IN green (the legacy warning / success rows). */
export function rowTone(row: Pick<ItemsObcbRow, 'stock_type'>): 'out' | 'in' | null {
  if (row.stock_type === 'OUT') return 'out'
  if (row.stock_type === 'IN') return 'in'
  return null
}

/** A red line goes above the first row of each group saved in the same second. */
export function startsGroup(rows: readonly Pick<ItemsObcbRow, 'added_at'>[], index: number): boolean {
  return index === 0 || rows[index]!.added_at !== rows[index - 1]!.added_at
}

/** Grams and Purity added up exactly (in ten-thousandths, as the values are stored). */
export function obcbTotals(rows: readonly Pick<ItemsObcbRow, 'grams' | 'purity'>[]): { grams: number; purity: number } {
  const sum = (key: 'grams' | 'purity') =>
    rows.reduce((total, row) => total + Math.round(Number(row[key]) * 10000), 0) / 10000
  return { grams: sum('grams'), purity: sum('purity') }
}

export function numbered(rows: readonly ItemsObcbRow[]): ItemsObcbListRow[] {
  return rows.map((row, index) => ({ ...row, sno: index + 1 }))
}

/** The User dropdown's text: "SAMEER(EMPLOYEE, 9000000003) ==> G = 69.781, P = 63.705, D = 21-Dec-2026". */
export function itemsObcbUserLabel(user: UserDetailListItem): string {
  const who = `${user.name}(${[user.type, user.phone_number].filter(Boolean).join(', ')})`
  // Balances come only for heads (and one's own row).
  if (user.gm === undefined && user.purity === undefined) return who
  const parts: string[] = []
  if (categoryShowsGrams(user.category_name)) parts.push(`G = ${obcbFigure(user.gm ?? 0)}`)
  if (categoryShowsPurity(user.category_name)) parts.push(`P = ${obcbFigure(user.purity ?? 0)}`)
  if (user.last_txn_date) parts.push(`D = ${formatDateOnly(user.last_txn_date)}`)
  return parts.length ? `${who} ==> ${parts.join(', ')}` : who
}

/** "Report: SAMEER ==> GOLD Items OB & CB" — whose ledger, and the item when one is picked. */
export function reportHeading(who: string | null | undefined, itemName: string | null | undefined): string {
  return `Report: ${[who, itemName].filter(Boolean).join(' ==> ')} Items OB & CB`
}

/** One cell as text, for the print. */
export function cellText(row: ItemsObcbListRow, key: string): string {
  switch (key) {
    case 'added_at':
      return formatDateTime(row.added_at)
    case 'item_name':
      return itemText(row)
    case 'grams':
    case 'touch':
    case 'purity':
    case 'ob_grams':
    case 'cb_grams':
    case 'ob_purity':
    case 'cb_purity':
      return obcbFigure(row[key])
    default:
      return String(row[key as keyof ItemsObcbListRow] ?? '')
  }
}

/** Rows fetched per request while collecting every page for the print. */
export const PRINT_PAGE_SIZE = 500

/** Every row for the filters (all pages), newest first as listed. */
export async function fetchAllItemsObcb(
  fetch: (query: ItemsObcbQuery) => Promise<ItemsObcbResult>,
  filters: ItemsObcbFilters,
): Promise<ItemsObcbRow[]> {
  const rows: ItemsObcbRow[] = []
  for (let page = 1; ; page++) {
    const result = await fetch({ ...filters, page_size: PRINT_PAGE_SIZE, page_no: page })
    rows.push(...result.records)
    if (result.records.length < PRINT_PAGE_SIZE || rows.length >= result.total_count) return rows
  }
}
