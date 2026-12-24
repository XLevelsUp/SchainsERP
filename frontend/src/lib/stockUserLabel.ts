import { categoryShowsPurity } from '@/lib/userCategory'
import { formatDateOnly } from '@/lib/date'
import type { UserDetailListItem } from '@/types'

/**
 * The Stocks page's user label, as the legacy Users dropdowns (the page's
 * and the GMS dialog's, 2026-12-24):
 * "NAME(ROLE, phone) ==> P = purity, D = last txn | Order Tot : 0  P : 0".
 * P follows the user's category: a GRAMS-only user reads 0. "Order Tot" and
 * its P are always 0 until Orders is built.
 */
export function stockUserLabel(user: UserDetailListItem): string {
  const purity = categoryShowsPurity(user.category_name) ? (user.purity ?? '0.000') : '0.000'
  const date = formatDateOnly(user.last_txn_date)
  return `${user.full_name}(${user.type ?? '—'}, ${user.phone_number}) ==> P = ${purity}, D = ${date} | Order Tot : 0  P : 0`
}
