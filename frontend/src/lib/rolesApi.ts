import { api as appApi, type ApiClient, type ApiResponse } from './api'
import type { CashActionKey, Role, RoleFormValues, RoleStatusResult } from '@/types'

const RESOURCE = '/roles'

// A role the backend has not given a status counts as active, so pickers keep
// every role until `is_active` is actually returned (see types/role.ts).
export const isRoleActive = (role: Role) => role.is_active !== false

// Written against ApiClient so the admin console reuses it with its own
// client (admin/lib/resources.ts). `rolesApi` below is the app's instance.
export function createRolesApi(api: ApiClient) {
  return {
    list: () => api.get<ApiResponse<Role[]>>(RESOURCE).then((r) => r.data),

    get: (id: number) => api.get<ApiResponse<Role>>(`${RESOURCE}/${id}`).then((r) => r.data),

    create: (payload: RoleFormValues) =>
      api.post<ApiResponse<Role>>(RESOURCE, payload).then((r) => r.data),

    update: (id: number, payload: Partial<RoleFormValues>) =>
      api.put<ApiResponse<Role>>(`${RESOURCE}/${id}`, payload).then((r) => r.data),

    remove: (id: number) => api.delete<ApiResponse<null>>(`${RESOURCE}/${id}`),

    // Admin console only, and it needs the special password: build this on
    // adminApiWithSpecialPassword(pw) (admin/lib/resources.ts).
    setStatus: (id: number, isActive: boolean) =>
      api
        .put<ApiResponse<RoleStatusResult>>(`${RESOURCE}/${id}/status`, { is_active: isActive })
        .then((r) => r.data),

    // Admin console only, no special password (2026-12-19): which Cash
    // Management buttons the role's users get. Answers with the saved role.
    setCashActions: (id: number, cashActions: CashActionKey[]) =>
      api
        .put<ApiResponse<Role>>(`${RESOURCE}/${id}/cash-actions`, { cash_actions: cashActions })
        .then((r) => r.data),
  }
}

export const rolesApi = createRolesApi(appApi)
