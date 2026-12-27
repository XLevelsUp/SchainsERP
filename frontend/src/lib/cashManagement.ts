import type { CashTxnHistoryRow, CashTxnHistoryType, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| Cash Management as the legacy screen (2026-12-26)
|--------------------------------------------------------------------------
| Read off the live legacy page (read-only):
|  - the Head / Users labels: "NIHAA(RAMESH) (HEAD) ==> Ex(+) 79.00 : D 21-Dec"
|    (the hand cash, "Bal(-)" when below zero, and the latest cash entry's day);
|  - the Out / In rows: EXPENSE tinted pink, INCOME blue, the rest plain;
|  - the Hidden tick boxes: one In and one Out entry of the same amount,
|    else "Amount mismatched.".
|--------------------------------------------------------------------------
*/

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const amountFormat = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

/** "2026-12-21 14:16:00" → "21-Dec" (read off the string: no timezone shift). */
export function dayMonth(value: string | null | undefined): string {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(value ?? '')
  if (!m) return ''
  return `${m[3]}-${MONTHS[Number(m[2]) - 1] ?? ''}`
}

/** "79.00" → "Ex(+) 79.00", "-40" → "Bal(-) 40.00" (the legacy sign words). */
export function cashSignText(value: string | number | null | undefined): string | null {
  const n = Number(value)
  if (value === null || value === undefined || value === '' || !Number.isFinite(n)) return null
  return n < 0 ? `Bal(-) ${amountFormat.format(Math.abs(n))}` : `Ex(+) ${amountFormat.format(n)}`
}

/**
 * The Head and Users dropdowns' label. Without a balance (the API withholds
 * it from a non-head) only "NAME (ROLE)".
 */
export function cashUserLabel(user: Pick<UserDetailListItem, 'name' | 'type' | 'hand_cash' | 'last_cash_txn_date'>): string {
  const base = `${user.name} (${user.type ?? '—'})`
  const sign = cashSignText(user.hand_cash)
  if (sign === null) return base
  // The legacy keeps ": D" even without a cash date ("FSA (CUSTOMER) ==> Ex(+) 0.00 : D").
  return `${base} ==> ${sign} : D ${dayMonth(user.last_cash_txn_date)}`.trimEnd()
}

/** The legacy row colour: EXPENSE pink, INCOME blue, other types none. */
export function cashRowTint(type: CashTxnHistoryType | string): string {
  if (type === 'EXPENSE') return 'bg-outflow-50'
  if (type === 'INCOME') return 'bg-sky-50'
  return ''
}

/** A ticked Hidden box: the entry and its amount. */
export type TickedEntry = Pick<CashTxnHistoryRow, 'txn_id' | 'amount'>

/** Amounts compared in paise, so "700" and "700.00" agree. */
function paise(value: string | number): number {
  const n = Number(value)
  return Number.isFinite(n) ? Math.round(n * 100) : NaN
}

export type HidePairState =
  | { ready: false; message: string | null }
  | { ready: true; inId: number; outId: number }

/**
 * The tick boxes' rule: exactly one In and one Out entry, same amount. With
 * fewer ticked nothing is said yet; a different amount is "Amount mismatched.".
 */
export function hidePairState(
  ticked: { in: readonly Pick<CashTxnHistoryRow, 'txn_id' | 'amount'>[]; out: readonly Pick<CashTxnHistoryRow, 'txn_id' | 'amount'>[] },
): HidePairState {
  if (ticked.in.length !== 1 || ticked.out.length !== 1) {
    return {
      ready: false,
      message: ticked.in.length > 1 || ticked.out.length > 1 ? 'Tick one In and one Out entry.' : null,
    }
  }
  const [inRow] = ticked.in
  const [outRow] = ticked.out
  if (paise(inRow!.amount) !== paise(outRow!.amount)) return { ready: false, message: 'Amount mismatched.' }
  return { ready: true, inId: inRow!.txn_id, outId: outRow!.txn_id }
}

/** "1,31,895" for a total line (whole rupees as on the legacy screen, paise when there are some). */
export function cashTotalText(value: string | number | null | undefined): string {
  const n = Number(value ?? 0)
  if (!Number.isFinite(n)) return '0'
  return Number.isInteger(n) ? n.toLocaleString('en-IN') : amountFormat.format(n)
}
