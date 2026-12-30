import { ApiError } from '@/lib/api'
import type { FormErrors } from './companyForm'

/** The server's field errors, or one message when there are none. */
export function readErrors(err: unknown, fallback: string): { errors: FormErrors; message: string } {
  if (!(err instanceof ApiError)) return { errors: {}, message: fallback }
  const errors = Object.fromEntries(Object.entries(err.errors ?? {}).map(([field, messages]) => [field, messages[0] ?? '']))
  return { errors, message: Object.keys(errors).length ? '' : err.message }
}
