import { ref } from 'vue'
import { createCompanyPasswordApi, specialPasswordError } from '@/lib/companyPassword'
import { ApiError } from '@/lib/api'
import { adminApi } from './adminApi'

/*
|--------------------------------------------------------------------------
| Per-day salary is masked on the Users page (agreed 2026-12-08)
|--------------------------------------------------------------------------
| The Users list, the View dialog and the edit form show ₹ and one star per
| digit of the whole rupees (₹1,250.00 → ₹****). The admin's special
| password reveals every salary on the page until the page is left or
| reloaded (UsersView calls forget() when it closes).
|
| A screen mask only (user's choice): the salaries are still in the users
| API's response. The password is checked with the console's
| verify-password endpoint, so wrong tries count towards its 5-try lock.
*/

/** ₹ plus one star per digit of the whole rupees; '' for no salary. */
export function maskSalary(value: string | number | null | undefined): string {
  const text = String(value ?? '').trim()
  if (text === '') return ''
  const rupees = (text.split('.')[0] ?? '').replace(/\D/g, '').replace(/^0+(?=\d)/, '') || '0'
  return `₹${'*'.repeat(rupees.length)}`
}

// One state for the whole Users page: list, View dialog and form together.
const revealed = ref(false)
const prompting = ref(false)
const submitting = ref(false)
const promptError = ref('')

const { verify } = createCompanyPasswordApi(adminApi)

function ask() {
  if (revealed.value) return
  promptError.value = ''
  prompting.value = true
}

async function confirm(specialPassword: string) {
  if (submitting.value) return
  submitting.value = true
  promptError.value = ''
  try {
    await verify(specialPassword)
    revealed.value = true
    prompting.value = false
  } catch (err) {
    promptError.value =
      specialPasswordError(err) ?? (err instanceof ApiError ? err.message : 'Could not check the special password.')
  } finally {
    submitting.value = false
  }
}

function cancel() {
  if (submitting.value) return
  prompting.value = false
}

/** Mask again (leaving the Users page). */
function forget() {
  revealed.value = false
  prompting.value = false
  promptError.value = ''
}

export function useSalaryReveal() {
  return { revealed, prompting, submitting, promptError, ask, confirm, cancel, forget }
}
