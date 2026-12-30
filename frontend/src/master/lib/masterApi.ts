import { API_BASE_URL, createApiClient, type ApiResponse } from '@/lib/api'
import type { LoginPayload, SessionAuthApi } from '@/lib/authApi'
import { masterSession } from '@/lib/authSession'
import type { Company, MasterUser } from '@/types'
import type { AdminForm, CompanyForm, NewCompanyForm } from './companyForm'

/*
| The master console's API (/api/v1/master, routes/master.php): sign-in, and
| the companies with their admins. It has no way to read inside a company.
*/
const masterApi = createApiClient({ baseUrl: `${API_BASE_URL}/master`, session: masterSession })

export const masterAuthApi: SessionAuthApi<MasterUser> = {
  login: (payload: LoginPayload) =>
    masterApi
      .post<ApiResponse<{ master: MasterUser; token: string }>>('/login', payload)
      .then((r) => ({ account: r.data.master, token: r.data.token })),
  logout: () => masterApi.post<ApiResponse<null>>('/logout', {}),
  me: () => masterApi.get<ApiResponse<MasterUser>>('/me').then((r) => r.data),
}

export const masterAccountApi = {
  changePassword: (payload: { current_password: string; password: string; password_confirmation: string }) =>
    masterApi.put<ApiResponse<MasterUser>>('/account/password', payload).then((r) => r.data),
}

// Text fields plus the logo, as multipart.
function toFormData(fields: Record<string, unknown>, logo: File | null): FormData {
  const data = new FormData()
  for (const [key, value] of Object.entries(fields)) {
    data.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value ?? ''))
  }
  if (logo) data.append('logo', logo)
  return data
}

export const companiesApi = {
  list: () => masterApi.get<ApiResponse<Company[]>>('/companies').then((r) => r.data),

  create: ({ logo, remove_logo: _unused, ...fields }: NewCompanyForm) =>
    masterApi.postForm<ApiResponse<Company>>('/companies', toFormData({ ...fields }, logo)).then((r) => r.data),

  // PHP reads multipart bodies on POST only, so PUT goes as _method.
  update: (id: number, { logo, ...fields }: CompanyForm) =>
    masterApi
      .postForm<ApiResponse<Company>>(`/companies/${id}`, toFormData({ _method: 'PUT', ...fields }, logo))
      .then((r) => r.data),

  setStatus: (id: number, isActive: boolean, currentPassword: string) =>
    masterApi
      .put<ApiResponse<Company>>(`/companies/${id}/status`, { is_active: isActive, current_password: currentPassword })
      .then((r) => r.data),

  saveAdmin: (id: number, form: AdminForm) =>
    masterApi.put<ApiResponse<Company>>(`/companies/${id}/admin`, form).then((r) => r.data),
}
