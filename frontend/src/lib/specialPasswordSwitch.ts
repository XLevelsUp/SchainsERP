import { ref } from 'vue'

// The special password switch (2026-12-23, for development). Its one setting
// is SPECIAL_PASSWORD_ENABLED in the backend's .env (App\Support\SpecialPassword);
// every API response carries it in this header, and the API client
// (lib/api.ts) copies it here. While it is off, SpecialPasswordDialog confirms
// itself without showing, and the inline special password fields (user form,
// opening balances, head mappings) are hidden and not required.
//
// It starts on, so nothing is skipped until the server has said so. The app's
// login-password prompt for deletes is a different check and always shows.

export const SPECIAL_PASSWORD_REQUIRED_HEADER = 'X-Special-Password-Required'

/** False only after the server said the special password is switched off. */
export const specialPasswordRequired = ref(true)

/** Reads the switch off an API response; a response without the header changes nothing. */
export function noteSpecialPasswordSwitch(headers: Pick<Headers, 'get'>): void {
  const value = headers.get(SPECIAL_PASSWORD_REQUIRED_HEADER)
  if (value === '0') specialPasswordRequired.value = false
  else if (value === '1') specialPasswordRequired.value = true
}
