// Reminders ("View Notes" on the Stocks page, the Dashboard's Reminders).
//
// apiResource('reminders'). Since 2026-12-16 every endpoint answers in the
// usual { success, message, data } envelope with the row below, and lists
// only the signed-in user's notes: the ones they added or that are assigned
// to them (ReminderController::mine). Another user's note is a 404.

/** One note, as every reminders endpoint returns it. */
export interface Reminder {
  id: number
  description: string
  is_completed: boolean
  /** Nullable: the FK is `onDelete('set null')`. */
  added_by: number | null
  added_by_name: string | null
  assign_to: number | null
  assign_to_name: string | null
  /** "YYYY-MM-DD" (a date column) or null. */
  remainder_at: string | null
  is_viewed: boolean
  /** "YYYY-MM-DD HH:MM:SS". */
  created_at: string | null
}

export interface ReminderCreate {
  description: string
  /** "YYYY-MM-DD". `nullable|date` server-side. */
  remainder_at: string
  /** `required|exists:user_details,user_id`. */
  assign_to: number
}

export type ReminderUpdate = Partial<ReminderCreate> & {
  is_completed?: boolean
  is_viewed?: boolean
}
