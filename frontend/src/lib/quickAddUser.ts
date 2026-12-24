import type { Role } from '@/types'
import { isValidPhone, PHONE_ERROR } from '@/lib/phone'

/*
| Add User on the Stocks page (agreed 2026-12-24): role, name, phone and
| Head lists; the admin fills in the rest in the console. The server
| (POST /user-details/quick-add) applies the same rules; these shape the
| dialog.
*/

export interface QuickAddUserForm {
  role_id: number | null
  name: string
  phone_no: string
  head_ids: number[]
}

/** Heads and the admin are created in the console only. */
const REFUSED_ROLES = ['ADMIN', 'HEAD']

/** The roles the dialog offers: active ones, without ADMIN and HEAD. */
export function quickAddRoles(roles: Role[]): Role[] {
  return roles.filter(
    (role) => role.is_active !== false && !REFUSED_ROLES.includes(role.role.trim().toUpperCase()),
  )
}

/** The signed-in user is always one of the heads (ticked and locked). */
export function withMe(headIds: number[], myId: number | null | undefined): number[] {
  if (myId == null || headIds.includes(myId)) return headIds
  return [myId, ...headIds]
}

/** Field errors before anything is sent; empty when the form can go. */
export function quickAddErrors(form: QuickAddUserForm): Partial<Record<keyof QuickAddUserForm, string>> {
  const errors: Partial<Record<keyof QuickAddUserForm, string>> = {}
  if (form.role_id === null) errors.role_id = 'Choose a role.'
  if (!form.name.trim()) errors.name = 'Name is required.'
  else if (form.name.trim().length > 55) errors.name = 'Name can be at most 55 characters.'
  if (!isValidPhone(form.phone_no)) errors.phone_no = PHONE_ERROR
  if (form.head_ids.length === 0) errors.head_ids = 'Choose at least one head.'
  return errors
}
