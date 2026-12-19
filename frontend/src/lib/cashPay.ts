import type { CashTxnSourceType } from '@/types'

/*
|--------------------------------------------------------------------------
| Pay / Receive balance preview (the CB row of the balance tables)
|--------------------------------------------------------------------------
| Mirrors CashTxnDetailService::storeIncome / storeExpense: cash on hand
| moves the Hand Cash column only, a bank payment the RTGS column only; the
| payer loses what the receiver gains. A Pay with "Amount Transfer From
| Head" No (2026-12-19) only records the amount, so nothing moves.
|--------------------------------------------------------------------------
*/

export interface CashBalance {
  cash: number
  rtgs: number
}

/** The longest Remainder the server takes (cash_txn_details.remainder). */
export const REMAINDER_MAX = 255

/**
 * A party's balance after the entry: `sign` -1 for the payer, +1 for the
 * receiver. Null until there's an amount to work from (shown as "—").
 */
export function balanceAfter(
  opening: CashBalance,
  amount: number | null,
  method: CashTxnSourceType,
  sign: 1 | -1,
  moves = true,
): CashBalance | null {
  if (amount === null || Number.isNaN(amount)) return null
  if (!moves) return { cash: opening.cash, rtgs: opening.rtgs }
  return method === 'CASH_ON_HAND'
    ? { cash: opening.cash + sign * amount, rtgs: opening.rtgs }
    : { cash: opening.cash, rtgs: opening.rtgs + sign * amount }
}
