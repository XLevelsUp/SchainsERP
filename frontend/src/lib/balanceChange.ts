/*
| The change row of the cash dialogs' balance tables (agreed 2026-12-21):
| between OB and CB, what the entry being typed adds to or takes off each
| column, worked out live as CB − OB. Display only: the dialogs' CB maths
| is untouched, so the row always agrees with the CB shown under it.
*/

export type ChangeTone = 'up' | 'down' | 'none'

// Three decimals cover rupees (2) and grams / purity (3) and drop the
// float noise of a subtraction (0.30000000000000004).
const PLACES = 1000

function finite(value: number | null | undefined): value is number {
  return value !== null && value !== undefined && Number.isFinite(value)
}

/** CB − OB, or null ("—") while either can't be shown. */
export function balanceChange(ob: number | null | undefined, cb: number | null | undefined): number | null {
  if (!finite(ob) || !finite(cb)) return null
  const change = Math.round((cb - ob) * PLACES) / PLACES
  return change === 0 ? 0 : change // never −0
}

/** "+5,000", "−5,000", "0", or "—" when it can't be worked out yet. */
export function formatChange(change: number | null): string {
  if (change === null) return '—'
  if (change === 0) return '0'
  const sign = change > 0 ? '+' : '−'
  return sign + Math.abs(change).toLocaleString()
}

export function changeTone(change: number | null): ChangeTone {
  if (change === null || change === 0) return 'none'
  return change > 0 ? 'up' : 'down'
}

// Green up, red down: the brand theme's success / destructive text colours.
export const CHANGE_TONE_CLASS: Record<ChangeTone, string> = {
  up: 'text-emerald-700',
  down: 'text-red-600',
  none: 'text-slate-500',
}
