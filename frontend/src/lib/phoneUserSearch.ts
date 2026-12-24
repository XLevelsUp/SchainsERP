/*
|--------------------------------------------------------------------------
| Stocks page Phone Number Search (2026-12-24)
|--------------------------------------------------------------------------
| Typing shows the users whose phone number holds the typed digits, listed
| as the Users dropdown lists them; text that isn't digits matches the label
| (name, role) instead. A full number that belongs to one user picks it at
| once, as the legacy search does when the 10th digit is typed.
|--------------------------------------------------------------------------
*/

export interface PhoneSearchUser {
  phone_number?: string | null
}

export const PHONE_DIGITS = 10

export function phoneDigits(text: string): string {
  return text.replace(/\D/g, '')
}

/** The users matching what was typed, in the list's own order. */
export function phoneSearchMatches<U extends PhoneSearchUser>(
  users: readonly U[],
  query: string,
  labelOf: (user: U) => string,
): U[] {
  const text = query.trim().toLowerCase()
  if (!text) return []
  const digits = phoneDigits(text)
  if (digits.length > 0 && digits.length === text.replace(/[\s+-]/g, '').length) {
    return users.filter((u) => phoneDigits(u.phone_number ?? '').includes(digits))
  }
  return users.filter((u) => labelOf(u).toLowerCase().includes(text))
}

/** The one user a full 10-digit number belongs to, else null. */
export function exactPhoneMatch<U extends PhoneSearchUser>(users: readonly U[], query: string): U | null {
  const digits = phoneDigits(query)
  if (digits.length !== PHONE_DIGITS) return null
  const found = users.filter((u) => phoneDigits(u.phone_number ?? '') === digits)
  return found.length === 1 ? found[0]! : null
}
