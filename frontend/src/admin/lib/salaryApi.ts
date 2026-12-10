import type { ApiClient, ApiResponse } from '@/lib/api'
import { specialPasswordHeaders } from '@/lib/companyPassword'
import type {
  SalaryComponent,
  SalaryComponentFormValues,
  SalaryDetail,
  SalaryDetailFormValues,
  SalaryDetailsResult,
  SalaryGiven,
  SalaryGivenFormValues,
  SalaryGivenResult,
} from '@/types'
import { adminApi, adminApiWithSpecialPassword } from './adminApi'

/*
| Salary (2026-12-10), console only: /admin/salary/*. Every list load sends
| the special password with that one request (never stored), and so does
| every delete. Saves need none and answer with the saved row.
*/
export function createSalaryApi(client: ApiClient) {
  return {
    listComponents: (specialPassword: string) =>
      client
        .get<ApiResponse<{ components: SalaryComponent[] }>>('/salary/components', specialPasswordHeaders(specialPassword))
        .then((r) => r.data.components),
    createComponent: (payload: SalaryComponentFormValues) =>
      client.post<ApiResponse<SalaryComponent>>('/salary/components', payload).then((r) => r.data),
    updateComponent: (id: number, payload: Partial<SalaryComponentFormValues>) =>
      client.put<ApiResponse<SalaryComponent>>(`/salary/components/${id}`, payload).then((r) => r.data),

    listDetails: (specialPassword: string) =>
      client
        .get<ApiResponse<SalaryDetailsResult>>('/salary/details', specialPasswordHeaders(specialPassword))
        .then((r) => r.data),
    createDetail: (payload: SalaryDetailFormValues) =>
      client.post<ApiResponse<SalaryDetail>>('/salary/details', payload).then((r) => r.data),

    listGiven: (specialPassword: string) =>
      client
        .get<ApiResponse<SalaryGivenResult>>('/salary/given', specialPasswordHeaders(specialPassword))
        .then((r) => r.data),
    createGiven: (payload: SalaryGivenFormValues) =>
      client.post<ApiResponse<SalaryGiven>>('/salary/given', payload).then((r) => r.data),
  }
}

export const salaryApi = createSalaryApi(adminApi)

/** Deletes go through a one-off client carrying the special password. */
export function salaryDeletes(specialPassword: string) {
  const client = adminApiWithSpecialPassword(specialPassword)
  return {
    removeComponent: (id: number) => client.delete<ApiResponse<null>>(`/salary/components/${id}`),
    removeDetail: (id: number) => client.delete<ApiResponse<null>>(`/salary/details/${id}`),
  }
}
