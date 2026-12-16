import { api, type ApiClient, type ApiResponse } from './api'
import { deleteBody } from './confirmDelete'
import type { Reminder, ReminderCreate, ReminderUpdate } from '@/types'

/*
|--------------------------------------------------------------------------
| Reminders: apiResource('reminders')
|--------------------------------------------------------------------------
| Backs the Stocks page's View Notes and the Dashboard's Reminders. Since
| 2026-12-16 (ReminderController rewrite) every endpoint answers in the
| { success, message, data } envelope with one flat row shape (ids plus
| names, `remainder_at` as "YYYY-MM-DD"), and the list holds only the
| signed-in user's notes: added by them or assigned to them. Open notes
| come first, earliest due date first, then the completed ones.
|
| added_by is set server-side from the token, never sent. A delete needs
| the user's login password (`current_password`, as every app delete).
|--------------------------------------------------------------------------
*/

const RESOURCE = '/reminders'

export function createRemindersApi(client: ApiClient) {
  return {
    list: () => client.get<ApiResponse<Reminder[]>>(RESOURCE).then((r) => r.data),

    create: (payload: ReminderCreate) =>
      client.post<ApiResponse<Reminder>>(RESOURCE, payload).then((r) => r.data),

    update: (id: number, payload: ReminderUpdate) =>
      client.put<ApiResponse<Reminder>>(`${RESOURCE}/${id}`, payload).then((r) => r.data),

    remove: (id: number, currentPassword: string) =>
      client.delete<ApiResponse<null>>(`${RESOURCE}/${id}`, deleteBody(currentPassword)),
  }
}

export const remindersApi = createRemindersApi(api)
