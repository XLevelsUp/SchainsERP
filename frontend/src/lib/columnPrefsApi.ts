import type { ColumnPreference } from './columnPrefs'
import type { ApiClient, ApiResponse } from './api'

// GET / PUT / DELETE column-preferences (2026-12-08): the signed-in
// account's own setup. The same routes exist in both realms.
export function createColumnPrefsApi(client: ApiClient) {
  return {
    list: () =>
      client.get<ApiResponse<Record<string, ColumnPreference>>>('/column-preferences').then((r) => r.data),
    save: (tableKey: string, preference: ColumnPreference) =>
      client.put<ApiResponse<ColumnPreference>>(`/column-preferences/${tableKey}`, preference).then((r) => r.data),
    reset: (tableKey: string) => client.delete<ApiResponse<null>>(`/column-preferences/${tableKey}`),
  }
}

export type ColumnPrefsApi = ReturnType<typeof createColumnPrefsApi>
