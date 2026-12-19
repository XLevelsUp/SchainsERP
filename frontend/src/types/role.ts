// RoleController. Roles are created and viewed in the admin console; the
// app reads them for its Role pickers.
export interface Role {
  id: number
  // Stored in capitals and unique ignoring case (RoleController).
  role: string
  added_at?: string
  touch: number | null
  // BACKEND_TODO §14, fixed 2026-11-20: the column exists and every response
  // carries it. Inactive roles drop out of the pickers for new assignments.
  // Still read through isRoleActive(), which treats a missing value as active.
  is_active?: boolean
  // Cash Management's buttons for the role's users (2026-12-19, set from the
  // console's Roles View). cash_actions is what was saved (null = never set);
  // allowed_cash_actions is what applies: never set = SALARY PAY and RECEIVE
  // only, every other role all seven (App\Support\CashActions).
  cash_actions?: CashActionKey[] | null
  allowed_cash_actions?: CashActionKey[]
}

// The seven Cash Management actions, as the backend names them
// (lib/cashActions.ts has their labels and order).
export type CashActionKey =
  | 'PAY'
  | 'PURCHASE_GOLD'
  | 'GOLD_TO_CASH'
  | 'RECEIVE'
  | 'CASH_TO_GOLD'
  | 'SALE_GOLD'
  | 'AUTO_ENTRY'

// Admin console: PUT /admin/roles/{id}/status (agreed 2026-11-23). Switching
// a role off also locks its users out of the app; users_count says how many.
export interface RoleStatusResult {
  id: number
  role: string
  is_active: boolean
  users_count: number
}

export interface RoleFormValues {
  role: string
  touch: number | null
  is_active: boolean
}
