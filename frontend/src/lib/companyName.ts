import { onMounted, ref } from 'vue'
import type { ApiClient, ApiResponse } from './api'

// The signed-in account's company name ("NIHAA JEWELS"), for the side menus'
// group heading and the prints. Changed on the master console's Companies page
// (2026-12-30). GET /settings/company_name in the app,
// /admin/settings/company_name in the console.

export const DEFAULT_COMPANY_NAME = 'Company'

/** The setting's value as a name, or the default when it's missing or not text. */
export function companyNameFrom(value: unknown): string {
  return typeof value === 'string' && value.trim() ? value.trim() : DEFAULT_COMPANY_NAME
}

/** "NIHAA JEWELS" → "Nihaa Customer Report", the legacy name of the Consolidated Reports list. */
export function companyReportTitle(companyName: string): string {
  const first = companyName.trim().split(/\s+/)[0] || DEFAULT_COMPANY_NAME
  return `${first.charAt(0).toUpperCase()}${first.slice(1).toLowerCase()} Customer Report`
}

export function useCompanyName(api: ApiClient) {
  const name = ref(DEFAULT_COMPANY_NAME)
  onMounted(async () => {
    try {
      const result = await api.get<ApiResponse<{ setting_value: unknown }>>('/settings/company_name')
      name.value = companyNameFrom(result.data.setting_value)
    } catch {
      // Keeps the default; the menu still works.
    }
  })
  return name
}
