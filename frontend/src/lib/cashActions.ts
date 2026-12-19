import type { CashActionKey, Role } from '@/types'

/*
|--------------------------------------------------------------------------
| Cash Management's buttons per role (agreed 2026-12-19)
|--------------------------------------------------------------------------
| Set on the console's Roles page (a role's View, no special password) and
| kept on the role (App\Support\CashActions). A role never set starts on its
| defaults: SALARY = PAY and RECEIVE, every other role all seven. Cash
| Management shows only the picked user's role's buttons, and the backend
| refuses the rest from every screen (422).
|--------------------------------------------------------------------------
*/

/** Every action, in the order of Cash Management's buttons. */
export const CASH_ACTIONS: readonly CashActionKey[] = [
  'PAY',
  'PURCHASE_GOLD',
  'GOLD_TO_CASH',
  'RECEIVE',
  'CASH_TO_GOLD',
  'SALE_GOLD',
  'AUTO_ENTRY',
]

export const CASH_ACTION_LABELS: Record<CashActionKey, string> = {
  PAY: 'PAY',
  PURCHASE_GOLD: 'Purchase Gold',
  GOLD_TO_CASH: 'Gold To Cash',
  RECEIVE: 'RECEIVE',
  CASH_TO_GOLD: 'Cash To Gold',
  SALE_GOLD: 'Sale Gold',
  AUTO_ENTRY: 'Auto Entry',
}

/** The two groups on Cash Management: cash leaves the head / reaches it. */
export const PAY_ACTIONS: readonly CashActionKey[] = ['PAY', 'PURCHASE_GOLD', 'GOLD_TO_CASH']
export const RECEIVE_ACTIONS: readonly CashActionKey[] = ['RECEIVE', 'CASH_TO_GOLD', 'SALE_GOLD', 'AUTO_ENTRY']
export const CASH_ACTION_GROUPS: readonly { key: 'pay' | 'receive'; label: string; actions: readonly CashActionKey[] }[] = [
  { key: 'pay', label: 'Pay', actions: PAY_ACTIONS },
  { key: 'receive', label: 'Receive', actions: RECEIVE_ACTIONS },
]

const isCashAction = (value: unknown): value is CashActionKey =>
  typeof value === 'string' && (CASH_ACTIONS as readonly string[]).includes(value)

/** In button order, unknown keys and repeats dropped. */
export function sortCashActions(actions: readonly string[]): CashActionKey[] {
  return CASH_ACTIONS.filter((action) => actions.includes(action))
}

/**
 * What a picked user (a module=cash list row) may do. A row without the
 * field (an older API) gets every button: the server still refuses.
 */
export function allowedCashActions(user: { cash_actions?: readonly string[] | null } | null | undefined): Set<CashActionKey> {
  const list = user?.cash_actions
  if (!Array.isArray(list)) return new Set(CASH_ACTIONS)
  return new Set(list.filter(isCashAction))
}

/** What a role allows now, for the console. */
export function roleCashActions(role: Pick<Role, 'cash_actions' | 'allowed_cash_actions'>): CashActionKey[] {
  const list = role.allowed_cash_actions ?? role.cash_actions
  return Array.isArray(list) ? sortCashActions(list) : [...CASH_ACTIONS]
}

/** "PAY, RECEIVE", "All seven" or "None", for a summary line. */
export function cashActionsSummary(actions: readonly CashActionKey[]): string {
  if (actions.length === 0) return 'None'
  if (actions.length === CASH_ACTIONS.length) return 'All seven'
  return sortCashActions(actions).map((action) => CASH_ACTION_LABELS[action]).join(', ')
}

export function sameCashActions(a: readonly CashActionKey[], b: readonly CashActionKey[]): boolean {
  const left = sortCashActions(a)
  const right = sortCashActions(b)
  return left.length === right.length && left.every((action, i) => action === right[i])
}
