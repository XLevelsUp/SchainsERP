import { api, type ApiClient, type ApiResponse } from './api'
import { specialPasswordHeaders } from './companyPassword'
import type { AppDashboard, ConsoleDashboard, Reminder } from '@/types'

/*
|--------------------------------------------------------------------------
| Dashboard (2026-12-16), the first menu item in both logins.
|--------------------------------------------------------------------------
| App: GET /dashboard, the signed-in user's own balance and today's entries;
| a head sees everyone's latest actions, anyone else their own.
| Console: GET /admin/dashboard with the special password on every load
| (as the company pages): every head's balance, today across all heads,
| users by role and everyone's latest actions.
|
| The figures come from the reports' own code (DashboardService), so they
| match Head Stocks and One Day Action. Nothing here recalculates them.
|--------------------------------------------------------------------------
*/

export function createAppDashboardApi(client: ApiClient) {
  return {
    get: () => client.get<ApiResponse<AppDashboard>>('/dashboard').then((r) => r.data),
  }
}

export const appDashboardApi = createAppDashboardApi(api)

export function createConsoleDashboardApi(client: ApiClient) {
  return {
    get: (specialPassword: string) =>
      client
        .get<ApiResponse<ConsoleDashboard>>('/dashboard', specialPasswordHeaders(specialPassword))
        .then((r) => r.data),
  }
}

/** Weights as the reports show them: up to 3 decimals (the API rounds to 3). */
export function formatGrams(value: number | string | null | undefined): string {
  if (value === null || value === undefined || value === '') return '—'
  const n = Number(value)
  return Number.isFinite(n) ? n.toLocaleString('en-IN', { maximumFractionDigits: 3 }) : '—'
}

/** Rupees with Indian grouping and always two decimals: 125000 → "₹1,25,000.00". */
export function formatCash(value: number | string | null | undefined): string {
  if (value === null || value === undefined || value === '') return '—'
  const n = Number(value)
  if (!Number.isFinite(n)) return '—'
  const text = Math.abs(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
  return `${n < 0 ? '−' : ''}₹${text}`
}

/** "1 entry", "3 entries". */
export function entriesLabel(count: number): string {
  return `${count} ${count === 1 ? 'entry' : 'entries'}`
}

// ---------------------------------------------------------------------------
// Reminders
// ---------------------------------------------------------------------------

export type ReminderDue = 'done' | 'overdue' | 'today' | 'upcoming' | 'undated'

/** Where a note stands on `today` ("YYYY-MM-DD"). */
export function reminderDue(row: Pick<Reminder, 'is_completed' | 'remainder_at'>, today: string): ReminderDue {
  if (row.is_completed) return 'done'
  if (!row.remainder_at) return 'undated'
  if (row.remainder_at < today) return 'overdue'
  return row.remainder_at === today ? 'today' : 'upcoming'
}

/** Open notes due today or earlier: the bell's count. */
export function dueReminderCount(rows: Reminder[], today: string): number {
  return rows.filter((r) => {
    const due = reminderDue(r, today)
    return due === 'overdue' || due === 'today'
  }).length
}

/**
 * The list's order, the same as the server's (ReminderController::index), so
 * a note added or completed on the page lands where a reload would put it:
 * open before completed, dated before undated, earliest due date first, then
 * the newest note first.
 */
export function sortReminders(rows: Reminder[]): Reminder[] {
  return [...rows].sort((a, b) => {
    if (a.is_completed !== b.is_completed) return a.is_completed ? 1 : -1
    if (!a.remainder_at !== !b.remainder_at) return a.remainder_at ? -1 : 1
    if (a.remainder_at && b.remainder_at && a.remainder_at !== b.remainder_at) {
      return a.remainder_at < b.remainder_at ? -1 : 1
    }
    return b.id - a.id
  })
}
