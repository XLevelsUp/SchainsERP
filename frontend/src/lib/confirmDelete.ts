import { reactive } from 'vue'
import { ApiError } from './api'

// Every delete asks for a password (agreed 2026-12-08): in the app the
// signed-in user's own login password (`current_password` in the body,
// EnsureLoginPassword), in the console the admin's special password
// (X-Special-Password, RequireSpecialPassword). It goes with that one
// request and is never stored.

/** SpecialPasswordDialog's wording when it asks for the login password. */
export const LOGIN_PASSWORD_PROMPT = {
  // Not the special password, so the development switch never skips it.
  kind: 'login' as const,
  label: 'Your login password',
  inputId: 'login_password_confirm',
  emptyMessage: 'Enter your login password.',
}

/** The app's DELETE body; nothing in the console, which sends a header. */
export function deleteBody(currentPassword?: string): { current_password: string } | undefined {
  return currentPassword === undefined ? undefined : { current_password: currentPassword }
}

/** What the prompt should show: a missing or wrong password, or the lock. Null for any other failure. */
export function deletePasswordError(err: unknown): string | null {
  if (!(err instanceof ApiError)) return null
  if (err.status === 429) return err.message
  if (err.status !== 422) return null
  return err.errors?.current_password?.[0] ?? err.errors?.special_password?.[0] ?? null
}

/**
 * One pending delete: ask(row) opens the prompt, confirm(password) runs it.
 * A wrong password keeps the prompt open with the server's message; any
 * other failure closes it and goes to onError.
 */
export function useConfirmedDelete<T>(options: {
  run: (target: T, password: string) => Promise<void>
  onError: (err: unknown) => void
}) {
  const state = reactive({
    target: null as T | null,
    submitting: false,
    error: '',
    ask(target: T) {
      state.error = ''
      state.target = target as typeof state.target
    },
    cancel() {
      if (!state.submitting) state.target = null
    },
    async confirm(password: string) {
      if (state.target === null || state.submitting) return
      state.submitting = true
      state.error = ''
      try {
        await options.run(state.target as T, password)
        state.target = null
      } catch (err) {
        const passwordError = deletePasswordError(err)
        if (passwordError) {
          state.error = passwordError
        } else {
          state.target = null
          options.onError(err)
        }
      } finally {
        state.submitting = false
      }
    },
  })
  return state
}
