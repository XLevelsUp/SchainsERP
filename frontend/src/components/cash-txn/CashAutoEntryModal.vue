<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { Minus, Plus } from 'lucide-vue-next'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseFileInput from '@/components/ui/BaseFileInput.vue'
import { cashAutoEntryApi } from '@/lib/cashAutoEntryApi'
import { cashCategoriesApi } from '@/lib/cashCategoriesApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { nowDateTimeInputValue, toBackendDateTime } from '@/lib/date'
import { ApiError } from '@/lib/api'
import { CHANGE_TONE_CLASS, balanceChange, changeTone, formatChange } from '@/lib/balanceChange'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { CashAutoEntryTransactionInput, CashCategory } from '@/types'

/*
|--------------------------------------------------------------------------
| Add Auto Entry — a self entry: the record of an expense
|--------------------------------------------------------------------------
| POST /cash-txn-details/auto-entry (PR #16), one or more rows in one call,
| type AUTO_ENTRY (the button that opens this modal).
|
| Whose cash moves (agreed 2026-12-19, "the head's, as today"): only the
| head's. CashAutoEntryService takes each row's amount off the head's Hand
| Cash (Given By = the head, Given To = the chosen user) and leaves the
| user's balance untouched, as the legacy code did. So the preview is the
| head's: the heading reads "HEAD : <head's cash now>" as the legacy one
| does, and the table shows the head's Total, OB now and CB after these rows.
|
| Laid out as the legacy dialog (2026-12-19): a NEW EXPENSE tag, then one
| line per row — Date-Time (now, can be changed; the entry is dated with it),
| Category, Amount, Remarks with the row's Photos under it, and − / + to
| remove the row or add one below it. Close left, Save right.
|--------------------------------------------------------------------------
*/

const props = defineProps<{
  headId: number
  headName: string
  cashUserId: number
  cashUserName: string
}>()

const emit = defineEmits<{ close: []; saved: [] }>()

const auth = useAuthStore()
const toastStore = useToastStore()

// The head's balances. Undefined when the signed-in user may not see them
// (the API leaves them out for non-heads), shown as "—".
const isLoadingBalance = ref(true)
const headBalance = reactive<{ cash: number | undefined; rtgs: number | undefined }>({
  cash: undefined,
  rtgs: undefined,
})

function toAmount(value: unknown): number | undefined {
  if (value === null || value === undefined || value === '') return undefined
  const n = Number(value)
  return Number.isFinite(n) ? n : undefined
}

async function loadHeadBalance() {
  isLoadingBalance.value = true
  try {
    const { user } = await userDetailsApi.get(props.headId)
    headBalance.cash = toAmount(user.rak_cash_balance)
    headBalance.rtgs = toAmount(user.rak_rtgs_balance)
  } catch {
    // Non-fatal — the form still works without the balance preview.
  } finally {
    isLoadingBalance.value = false
  }
}
onMounted(loadHeadBalance)

const categories = ref<CashCategory[]>([])
// Also the Category dropdown's reload button, which surfaces a failure itself.
async function reloadCategories() {
  categories.value = (await cashCategoriesApi.list()).filter((c) => c.is_active)
}
async function loadCategories() {
  try {
    await reloadCategories()
  } catch {
    // Non-fatal — rows can still be saved with category left unset.
  }
}
onMounted(loadCategories)

const categoryOptions = computed(() =>
  categories.value.map((c) => ({
    value: c.category_id,
    label: c.category_type ? `${c.category_name} (${c.category_type})` : c.category_name,
  })),
)

function makeEmptyRow(): CashAutoEntryTransactionInput {
  return { amount: null, category_id: null, remarks: '', added_at: nowDateTimeInputValue(), images: [] }
}

const rows = reactive<CashAutoEntryTransactionInput[]>([makeEmptyRow()])
const fieldErrors = reactive<Record<string, string>>({})
const formError = ref('')
const isSaving = ref(false)

// + adds a row under the one it sits on, as in the legacy dialog.
function addRowAfter(index: number) {
  rows.splice(index + 1, 0, makeEmptyRow())
}
function removeRow(index: number) {
  rows.splice(index, 1)
}

function clearFieldErrors() {
  Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key])
}

const total = computed(() => rows.reduce((sum, r) => sum + (r.amount ?? 0), 0))

// Every row is a cash expense off the head's Hand Cash; RTGS never moves.
// CB stays "—" until a row has an amount.
const headObTotal = computed(() =>
  headBalance.cash === undefined || headBalance.rtgs === undefined ? null : headBalance.cash + headBalance.rtgs,
)
const headCbTotal = computed(() =>
  headObTotal.value === null || total.value <= 0 ? null : headObTotal.value - total.value,
)

// The change row between OB and CB (lib/balanceChange.ts), live as rows are
// typed. It is minus the rows' total whatever the OB, so it shows even when
// the head's balance is withheld or didn't load (OB and CB then stay "—").
const headChange = computed(() => {
  const change = total.value > 0 ? balanceChange(0, -total.value) : null
  return { text: formatChange(change), tone: CHANGE_TONE_CLASS[changeTone(change)] }
})

function fmt(value: number | null | undefined) {
  return value === null || value === undefined || !Number.isFinite(value) ? '—' : value.toLocaleString()
}

function validate(): boolean {
  clearFieldErrors()
  formError.value = ''

  if (rows.length === 0) {
    formError.value = 'Add at least one row.'
  }

  rows.forEach((row, index) => {
    if (row.amount === null || row.amount < 0.01) {
      fieldErrors[`transactions.${index}.amount`] = `Row ${index + 1}: amount is required (min 0.01).`
    }
    const oversized = row.images.find((f) => f.size > 5 * 1024 * 1024)
    if (oversized) {
      fieldErrors[`transactions.${index}.images`] =
        `Row ${index + 1}: ${oversized.name} is over 5 MB.`
    }
  })

  const firstError = formError.value || Object.values(fieldErrors)[0]
  if (firstError) {
    formError.value = firstError
    toastStore.show(firstError, 'error')
    return false
  }
  return true
}

async function handleSubmit() {
  if (!validate()) return

  isSaving.value = true
  try {
    const actingUserId = auth.user?.user_id ?? 1
    const result = await cashAutoEntryApi.create(
      {
        type: 'AUTO_ENTRY',
        head_id: props.headId,
        cash_user_id: props.cashUserId,
        // An emptied Date-Time goes as none: the server dates the entry now.
        transactions: rows.map((r) => ({ ...r, added_at: toBackendDateTime(r.added_at) })),
      },
      actingUserId,
    )
    toastStore.show(`${result.length} auto entry row(s) saved successfully.`, 'success')
    emit('saved')
  } catch (err) {
    if (err instanceof ApiError) {
      formError.value = err.message
      if (err.errors) {
        for (const [key, messages] of Object.entries(err.errors)) {
          fieldErrors[key] = messages[0]
        }
        toastStore.show(Object.values(err.errors)[0]?.[0] ?? err.message, 'error')
      } else {
        toastStore.show(err.message, 'error')
      }
    } else {
      formError.value = 'Failed to save auto entry rows.'
      toastStore.show('Failed to save auto entry rows.', 'error')
    }
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <BaseModal title="Add Auto Entry" max-width="max-w-6xl" @close="emit('close')">
    <p
      v-if="formError"
      class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      {{ formError }}
    </p>

    <!-- Legacy: "NIHAA(MITHUN) : 0" — the head and its cash now. -->
    <p class="text-center text-base font-medium text-slate-900" data-testid="ae-head">
      {{ headName }} : <span class="tabular-nums">{{ isLoadingBalance ? '…' : fmt(headBalance.cash) }}</span>
    </p>

    <div
      v-if="isLoadingBalance"
      class="h-[6.5rem] w-full max-w-md animate-pulse rounded-lg border border-slate-200 bg-slate-50"
    />
    <table
      v-else
      class="w-full max-w-md overflow-hidden rounded-lg border border-slate-200 text-sm"
      data-testid="ae-balance"
    >
      <thead>
        <tr class="bg-slate-50 text-left text-xs font-semibold text-slate-600">
          <th class="px-3 py-2">{{ headName }}</th>
          <th class="px-3 py-2 text-right">Total</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <tr>
          <td class="px-3 py-2 font-medium text-slate-500">OB</td>
          <td class="px-3 py-2 text-right tabular-nums text-slate-700">{{ fmt(headObTotal) }}</td>
        </tr>
        <tr data-testid="ae-balance-change">
          <td class="px-3 py-2 font-medium text-slate-500">Txn</td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums" :class="headChange.tone">{{ headChange.text }}</td>
        </tr>
        <tr class="bg-rose-50/50">
          <td class="px-3 py-2 font-medium text-slate-500">CB</td>
          <td class="px-3 py-2 text-right font-semibold tabular-nums text-slate-900">{{ fmt(headCbTotal) }}</td>
        </tr>
      </tbody>
    </table>

    <form class="flex flex-col gap-3" @submit.prevent="handleSubmit">
      <div>
        <span
          class="inline-block rounded bg-emerald-700 px-1.5 py-0.5 text-[11px] font-semibold tracking-wide text-white uppercase"
        >
          New Expense
        </span>
      </div>

      <div class="overflow-x-auto rounded-lg border border-slate-200">
        <table class="w-full min-w-[56rem] text-sm" data-testid="ae-rows">
          <thead class="bg-slate-50 text-left text-xs font-semibold text-slate-600">
            <tr>
              <th class="w-52 px-3 py-2">Date-Time</th>
              <th class="w-56 px-3 py-2">Category</th>
              <th class="w-40 px-3 py-2">Amount</th>
              <th class="px-3 py-2">Remarks</th>
              <th class="w-20 px-3 py-2"><span class="sr-only">Remove or add a row</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="(row, index) in rows" :key="index" class="align-top">
              <td class="px-3 py-2">
                <BaseInput
                  :id="`added_at_${index}`"
                  v-model="row.added_at"
                  type="datetime-local"
                  size="sm"
                  :aria-label="`Date-Time, row ${index + 1}`"
                />
              </td>
              <td class="relative px-3 py-2">
                <label :for="`category_${index}`" class="sr-only">Category, row {{ index + 1 }}</label>
                <BaseSelect
                  :id="`category_${index}`"
                  :model-value="row.category_id"
                  size="sm"
                  placeholder="Choose Category"
                  :options="categoryOptions"
                  :reload="reloadCategories"
                  @update:model-value="(v) => (row.category_id = v as number | null)"
                />
              </td>
              <td class="px-3 py-2">
                <BaseInput
                  :id="`amount_${index}`"
                  :model-value="row.amount === null ? '' : String(row.amount)"
                  type="number"
                  step="0.001"
                  required
                  size="sm"
                  :aria-label="`Amount, row ${index + 1}`"
                  :error="fieldErrors[`transactions.${index}.amount`]"
                  @update:model-value="(v) => (row.amount = v === '' ? null : Number(v))"
                />
              </td>
              <td class="px-3 py-2">
                <div class="flex flex-col gap-2">
                  <BaseInput
                    :id="`remarks_${index}`"
                    v-model="row.remarks"
                    size="sm"
                    :aria-label="`Remarks, row ${index + 1}`"
                  />
                  <BaseFileInput
                    :id="`images_${index}`"
                    v-model="row.images"
                    label="Photos"
                    hint="JPG, PNG, or WEBP, up to 5 MB each."
                  />
                  <p v-if="fieldErrors[`transactions.${index}.images`]" class="text-sm text-red-600">
                    {{ fieldErrors[`transactions.${index}.images`] }}
                  </p>
                </div>
              </td>
              <td class="px-3 py-2">
                <div class="flex gap-1">
                  <button
                    type="button"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md bg-red-600 text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-40"
                    :aria-label="`Remove row ${index + 1}`"
                    :disabled="rows.length === 1"
                    @click="removeRow(index)"
                  >
                    <Minus class="h-4 w-4" />
                  </button>
                  <button
                    type="button"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md bg-emerald-700 text-white hover:bg-emerald-800"
                    :aria-label="`Add a row after row ${index + 1}`"
                    @click="addRowAfter(index)"
                  >
                    <Plus class="h-4 w-4" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="flex items-center justify-between gap-3 border-t border-slate-200 pt-4">
        <BaseButton variant="secondary" type="button" @click="emit('close')">Close</BaseButton>
        <BaseButton type="submit" :disabled="isSaving">
          {{ isSaving ? 'Saving…' : 'Save' }}
        </BaseButton>
      </div>
    </form>
  </BaseModal>
</template>
