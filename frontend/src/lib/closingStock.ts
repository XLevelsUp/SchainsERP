import { api as appApi, type ApiClient, type ApiResponse } from './api'
import { specialPasswordHeaders } from './companyPassword'
import { formatBalance } from './rolesHistory'
import type { ClosingStockItemSetting, ClosingStockResult } from '@/types'

// Closing Stock (2026-12-02): the requests, the figure wording and the CSVs,
// shared by the app (/stock/reports, heads only) and the console (/reports
// on its own client). Every request carries the special password; the two
// settings answer with the refreshed report for the date.

export function createClosingStockApi(client: ApiClient, prefix: string) {
  const path = `${prefix}/closing-stock`
  return {
    get: (date: string, specialPassword: string) =>
      client
        .get<ApiResponse<ClosingStockResult>>(`${path}?date=${encodeURIComponent(date)}`, specialPasswordHeaders(specialPassword))
        .then((r) => r.data),
    setPerGramPrice: (date: string, perGramPrice: string, specialPassword: string) =>
      client
        .put<ApiResponse<ClosingStockResult>>(
          `${path}/per-gram-price`,
          { date, per_gram_price: perGramPrice },
          specialPasswordHeaders(specialPassword),
        )
        .then((r) => r.data),
    setItemSettings: (date: string, items: ClosingStockItemSetting[], specialPassword: string) =>
      client
        .put<ApiResponse<ClosingStockResult>>(`${path}/item-settings`, { date, items }, specialPasswordHeaders(specialPassword))
        .then((r) => r.data),
  }
}

export const closingStockApi = createClosingStockApi(appApi, '/stock/reports')

/** A gold figure as the legacy screen shows it: up to 3 decimals, "-0" kept. */
export function gold(value: string | null | undefined): string {
  return formatBalance(value, 3) || '0'
}

/** A rupee figure: up to 2 decimals. */
export function money(value: string | null | undefined): string {
  return formatBalance(value, 2) || '0'
}

/** A salary figure: whole rupees (2026-12-08). Display only; the calculation uses the stored value. */
export function rupees(value: string | null | undefined): string {
  return formatBalance(value, 0) || '0'
}

/** A Head Wise / Role Wise cell: NIL where there's nothing. */
export function nil(value: string | null, places = 3): string {
  return value === null ? 'NIL' : formatBalance(value, places) || '0'
}

/** The Total line's working, as on the legacy screen: ((100+7531) / 13000) => 0.587 + 0.000 = 0.587 */
export function totalFormula(r: ClosingStockResult): string | null {
  const c = r.closing
  if (r.per_gram_price === null || c.cash_purity === null || c.total === null) return null
  return `((${money(c.per_day_expense)}+${rupees(c.per_day_salary)}) / ${money(r.per_gram_price)}) => ${c.cash_purity} + ${c.complete_history_purity} = ${c.total}`
}

/** The Answer line's working: ((0.085 + 0 + 0 + 0 + 0)) => 0.085 ==> (0.085 - 0.587) = -0.502 */
export function answerFormula(r: ClosingStockResult): string | null {
  const c = r.closing
  if (c.total === null || c.answer === null) return null
  return `((${c.answer_terms.map(gold).join(' + ')})) => ${gold(c.answer_wastage)} ==> (${gold(c.answer_wastage)} - ${gold(c.total)}) = ${gold(c.answer)}`
}

/** The comparison's last line: Answer(7.531+40.908 = 48.439 => 48.439 - 47.82) */
export function comparisonFormula(r: ClosingStockResult): string | null {
  const c = r.comparison
  if (c.role_cash === null || c.actual === null || r.closing.closing_stock === null) return null
  return `Answer(${gold(c.role_cash)}+${gold(c.role_gold)} = ${gold(c.actual)} => ${gold(c.actual)} - ${gold(r.closing.closing_stock)})`
}

export function comparisonLabel(status: ClosingStockResult['comparison']['status']): string {
  if (status === 'excess') return 'Inhand Excess'
  if (status === 'shortage') return 'Shortage'
  return ''
}

function csvCell(value: unknown): string {
  return `"${String(value ?? '').replace(/"/g, '""')}"`
}
function csvLine(cells: unknown[]): string {
  return cells.map(csvCell).join(',')
}

/** Head Wise Report: one row per head, then Total, Touch, Answer and Grand Total. */
export function headWiseCsv(r: ClosingStockResult): string {
  const h = r.head_wise
  const lines = [csvLine(['Heads', ...h.items.map((i) => i.item_name), 'Total'])]
  for (const head of h.heads) {
    lines.push(csvLine([head.name, ...head.cells.map((c) => (c.grams === null ? 'NIL' : c.grams)), head.total]))
  }
  lines.push(csvLine(['Total', ...h.items.map((i) => i.total ?? 'NIL'), '']))
  lines.push(csvLine(['Touch', ...h.items.map((i) => i.touch ?? 'NOT SET'), '']))
  lines.push(csvLine(['Answer', ...h.items.map((i) => i.answer ?? 'NIL'), '']))
  lines.push(csvLine(['Grand Total', h.grand_total]))
  return lines.join('\n')
}

/** Role Wise Cash Report: BANK and each role, the Total and the Answer (Total / rate). */
export function roleCashCsv(r: ClosingStockResult): string {
  const lines = [csvLine(['Roles', 'Cash Total'])]
  for (const row of r.role_cash.rows) lines.push(csvLine([row.label, row.total ?? 'NIL']))
  lines.push(csvLine(['Total', r.role_cash.total]))
  lines.push(csvLine([`Answer (${money(r.role_cash.total)}/${r.per_gram_price === null ? '-' : money(r.per_gram_price)})`, r.role_cash.answer ?? '']))
  return lines.join('\n')
}

/** Role Wise Gold Report: each role's purity total and the Total. */
export function roleGoldCsv(r: ClosingStockResult): string {
  const lines = [csvLine(['Roles', 'Gold Total'])]
  for (const row of r.role_gold.rows) lines.push(csvLine([row.label, row.total ?? 'NIL']))
  lines.push(csvLine(['Total', r.role_gold.total]))
  return lines.join('\n')
}

export type ClosingStockExport = 'head-wise' | 'role-cash' | 'role-gold'

export function closingStockCsv(kind: ClosingStockExport, r: ClosingStockResult): string {
  if (kind === 'head-wise') return headWiseCsv(r)
  if (kind === 'role-cash') return roleCashCsv(r)
  return roleGoldCsv(r)
}

/**
 * The Item Settings form's input checked as the server will: empty (not
 * set, 0%) or 0 to 100 with up to 3 decimals. Returns the error, or ''.
 */
export function itemSettingError(value: string): string {
  const text = value.trim()
  if (text === '') return ''
  if (!/^\d+(\.\d{1,3})?$/.test(text)) return 'A number with up to 3 decimals.'
  if (Number(text) > 100) return 'At most 100.'
  return ''
}

/** The Per Gram Price input: more than 0, up to 2 decimals. Returns the error, or ''. */
export function perGramPriceError(value: string): string {
  const text = value.trim()
  if (text === '') return 'Enter the per gram price.'
  if (!/^\d+(\.\d{1,2})?$/.test(text)) return 'A number with up to 2 decimals.'
  if (Number(text) <= 0) return 'More than 0.'
  return ''
}
