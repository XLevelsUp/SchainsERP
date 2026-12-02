import { ref } from 'vue'
import { ApiError, api as appApi, type ApiClient, type ApiResponse } from './api'

// The company group's pages (agreed 2026-12-02): every load needs an admin's
// special password, in both logins. It's sent in the same header the console
// uses for its sensitive changes, and never stored: each load asks again.
//  - Console: the signed-in admin's own special password (RequireSpecialPassword).
//  - App: any active admin's special password (EnsureCompanyPassword); app
//    users have none of their own.

// The header both checks read (App\Support\AdminAccess).
export const SPECIAL_PASSWORD_HEADER = 'X-Special-Password'

export function specialPasswordHeaders(specialPassword: string): Record<string, string> {
  return { [SPECIAL_PASSWORD_HEADER]: specialPassword }
}

/** The check for the company pages that load nothing yet. */
export function createCompanyPasswordApi(client: ApiClient) {
  return {
    verify: (specialPassword: string) =>
      client.post<ApiResponse<null>>('/company/verify-password', {}, specialPasswordHeaders(specialPassword)),
  }
}

export const companyPasswordApi = createCompanyPasswordApi(appApi)

/**
 * What the password prompt should show for a failed load: the 422 on
 * `special_password` (missing or wrong) or the 429 lock. Null when the
 * failure isn't about the password, so the page shows it as a load error.
 */
export function specialPasswordError(err: unknown): string | null {
  if (!(err instanceof ApiError)) return null
  if (err.status === 422 && err.errors?.special_password?.length) return err.errors.special_password[0]
  if (err.status === 429) return err.message
  return null
}

/** The prompt's wording: an admin types their own password; anyone else, an admin's. */
export function specialPasswordMessage(pageTitle: string, isConsole: boolean): string {
  return isConsole
    ? `${pageTitle} needs your special password each time it loads.`
    : `${pageTitle} needs an admin's special password each time it loads.`
}

/**
 * A company page's data, loaded only with the special password (2026-12-02):
 * requestLoad() opens the prompt (on opening, Refresh, Export, a filter
 * change), confirm(password) runs the one request. A wrong password keeps
 * the prompt open with the server's message; any other failure closes it
 * and shows `loadError`. Bind `prompt` / `promptError` / `isLoading` to a
 * SpecialPasswordDialog.
 */
export function useCompanyLoad<T>(options: {
  fetch: (specialPassword: string) => Promise<T>
  onLoaded?: (data: T, exportAfter: boolean) => void
  onCancel?: () => void
}) {
  const result = ref<T | null>(null)
  const isLoading = ref(false)
  const loadError = ref('')
  const prompt = ref<{ exportAfter: boolean } | null>(null)
  const promptError = ref('')

  function requestLoad(exportAfter = false) {
    promptError.value = ''
    prompt.value = { exportAfter }
  }

  async function confirm(specialPassword: string) {
    if (!prompt.value || isLoading.value) return
    const { exportAfter } = prompt.value
    isLoading.value = true
    promptError.value = ''
    loadError.value = ''
    try {
      const data = await options.fetch(specialPassword)
      result.value = data
      prompt.value = null
      options.onLoaded?.(data, exportAfter)
    } catch (err) {
      const message = specialPasswordError(err)
      if (message) {
        promptError.value = message
      } else {
        prompt.value = null
        loadError.value = err instanceof ApiError ? err.message : 'Failed to load the report.'
      }
    } finally {
      isLoading.value = false
    }
  }

  function cancel() {
    if (isLoading.value) return
    prompt.value = null
    options.onCancel?.()
  }

  return { result, isLoading, loadError, prompt, promptError, requestLoad, confirm, cancel }
}
