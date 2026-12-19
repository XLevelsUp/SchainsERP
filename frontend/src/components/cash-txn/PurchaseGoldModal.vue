<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { Minus, Plus } from 'lucide-vue-next'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseSwitch from '@/components/ui/BaseSwitch.vue'
import BaseFileInput from '@/components/ui/BaseFileInput.vue'
import PartyBalanceCards from './PartyBalanceCards.vue'
import { purchaseGoldApi } from '@/lib/purchaseGoldApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { useItemBalances } from '@/lib/ownItemBalances'
import { sourceTypeOptions } from '@/lib/cashTxnOptions'
import { ApiError } from '@/lib/api'
import { CORRECTION_NOTE, toNumber, toSourceInputs } from '@/lib/goldCorrection'
import { useToastStore } from '@/stores/toast'
import type {
  BankDetail,
  CashTxnSourceType,
  CategoryName,
  GoldCorrection,
  Item,
  PurchaseGoldAmountSourceInput,
  PurchaseGoldType,
} from '@/types'

/*
|--------------------------------------------------------------------------
| Purchase Gold modal — head buys gold from a customer, paying cash
|--------------------------------------------------------------------------
| Same POST /purchase-gold flow as the standalone page, minus the head/
| customer pickers — already fixed by the Cash Management hub selection.
|
| With `correction` set, it opens prefilled to correct an existing entry
| (heads only, BACKEND_TODO §17 phase 3): saving reverses the original and
| posts the corrected one. Item and "transfer to head" are locked, there's
| no receipt upload, and no balance preview (it would show today's balances
| without the original taken off).
|
| Laid out as the legacy dialog (agreed 2026-12-19): "HEAD to CUSTOMER :",
| the two balance tables (Cash / RTGS / Total / Grams / Purity), then Total
| Cash | Taken, Amount Given To Purchaser (amnt_transfer_to_head), Per Gram
| Cash, Purity | Taken Purity, Touch, Grams | Taken Grams, Photos, Item
| ("METAL => 122.37": the head's grams of it) and the Amount Sources table,
| Close left and Save right. There's no Remarks field (as legacy), so a new
| entry gets the automatic remark; a correction keeps the original's. Item
| sits below Touch, so picking it no longer changes Touch (starts at 100).
| The fields sent and the calculations are unchanged.
|--------------------------------------------------------------------------
*/

const props = defineProps<{
  headId: number
  headName: string
  customerId: number
  customerName: string
  items: Item[]
  banks: BankDetail[]
  reloadItems?: () => unknown
  reloadBanks?: () => unknown
  correction?: GoldCorrection
}>()

const emit = defineEmits<{ close: []; saved: [] }>()

const toastStore = useToastStore()

// Each item with the grams the head holds of it, as the legacy "METAL =>
// 122.37". Not loaded for a correction: its item is locked.
const headItemBalances = useItemBalances(() => (props.correction ? null : props.headId))
const itemOptions = computed(() =>
  props.items.map((i) => ({
    value: i.item_id,
    label: i.item_name,
    hint: headItemBalances.balanceHint(i.item_id),
  })),
)
const bankOptions = computed(() =>
  props.banks.map((b) => ({ value: b.bank_id, label: b.account_name || `#${b.bank_id}` })),
)

function makeEmptySource(): PurchaseGoldAmountSourceInput {
  return { source: 'CASH_ON_HAND', bank_id: null, amount: null }
}

const form = reactive({
  type: 'HEAD' as PurchaseGoldType,
  item_id: null as number | null,
  total_cash: null as number | null,
  touch: 100 as number | null,
  per_gram_cash: null as number | null,
  amnt_transfer_to_head: true,
  remarks: '',
  retailer_id: null as number | null,
  amount_sources: [makeEmptySource()],
})
const images = ref<File[]>([])
const fieldErrors = reactive<Record<string, string>>({})
const formError = ref('')
const isSaving = ref(false)

// Total cash and per-gram cash are what the operator actually types —
// purity and total grams are derived from them, the reverse of the old
// "type the weight, cash is calculated" flow. Same underlying relationship
// (purity = grams * touch / 100), just solved for a different variable.
const purity = computed(() => {
  if (form.total_cash === null || form.per_gram_cash === null || form.per_gram_cash === 0) return null
  return Number((form.total_cash / form.per_gram_cash).toFixed(4))
})
const totalGrams = computed(() => {
  if (purity.value === null || form.touch === null || form.touch === 0) return null
  return Number(((purity.value * 100) / form.touch).toFixed(4))
})

// Taken * — partial-delivery tracking. Each auto-fills to match the full
// calculated/entered amount whenever it changes, but stays independently
// editable once the operator touches it (so entering a smaller "taken"
// value for a partial delivery doesn't keep getting overwritten).
const takenTotalCash = ref<number | null>(null)
const takenTotalCashTouched = ref(false)
watch(
  () => form.total_cash,
  (v) => {
    if (!takenTotalCashTouched.value) takenTotalCash.value = v
  },
)

const takenPurity = ref<number | null>(null)
const takenPurityTouched = ref(false)
watch(purity, (v) => {
  if (!takenPurityTouched.value) takenPurity.value = v
})

const takenTotalGrams = ref<number | null>(null)
const takenTotalGramsTouched = ref(false)
watch(totalGrams, (v) => {
  if (!takenTotalGramsTouched.value) takenTotalGrams.value = v
})

// Balance preview — OB is fetched regardless of Type (it's just each
// party's current standing). CB is only projected for the standard HEAD
// flow (head buys gold, pays cash): gold moves grams/purity 1:1 with the
// calculated total_grams/purity, split across Hand Cash/RTGS by each
// payment source's type, same as PurchaseGoldService. OUT_CASH_CONVERTER's
// accounting direction isn't documented on the frontend, so no CB preview
// is shown for it rather than guessing — OB alone still displays.
const isLoadingBalance = ref(true)
const headBalance = reactive({ cash: 0, rtgs: 0, grams: 0, purity: 0 })
const customerBalance = reactive({ cash: 0, rtgs: 0, grams: 0, purity: 0 })
// Display only — PartyBalanceCards zeroes the measure the customer isn't kept in.
const customerCategory = ref<CategoryName | null>(null)

async function loadBalances() {
  isLoadingBalance.value = true
  try {
    const [headRes, customerRes] = await Promise.all([
      userDetailsApi.get(props.headId),
      userDetailsApi.get(props.customerId),
    ])
    headBalance.cash = headRes.user.rak_cash_balance
    headBalance.rtgs = headRes.user.rak_rtgs_balance
    headBalance.grams = headRes.user.grams_grand_total
    headBalance.purity = headRes.user.purity_grand_total
    customerBalance.cash = customerRes.user.rak_cash_balance
    customerBalance.rtgs = customerRes.user.rak_rtgs_balance
    customerBalance.grams = customerRes.user.grams_grand_total
    customerBalance.purity = customerRes.user.purity_grand_total
    customerCategory.value = customerRes.user.category_name
  } catch {
    // Non-fatal — the form still works without the balance preview.
  } finally {
    isLoadingBalance.value = false
  }
}

function prefillFromCorrection() {
  const input = props.correction?.input
  if (!input) return
  form.type = (input.type as PurchaseGoldType | undefined) ?? 'HEAD'
  form.item_id = input.item_id ?? null
  form.total_cash = toNumber(input.total_cash)
  form.per_gram_cash = toNumber(input.per_gram_cash)
  form.touch = toNumber(input.touch)
  form.amnt_transfer_to_head = input.amnt_transfer_to_head ?? true
  form.remarks = input.remarks ?? ''
  form.retailer_id = input.retailer_id
  form.amount_sources = toSourceInputs(input)

  // A "taken" figure below the full amount was a deliberate partial
  // delivery: keep it instead of letting it follow the totals again.
  const keepTaken = (taken: string | null | undefined, full: string | undefined) =>
    taken !== null && taken !== undefined && toNumber(taken) !== toNumber(full)
  if (keepTaken(input.taken_total_cash, input.total_cash)) {
    takenTotalCashTouched.value = true
    takenTotalCash.value = toNumber(input.taken_total_cash)
  }
  if (keepTaken(input.taken_purity, input.purity)) {
    takenPurityTouched.value = true
    takenPurity.value = toNumber(input.taken_purity)
  }
  if (keepTaken(input.taken_total_grams, input.total_grams)) {
    takenTotalGramsTouched.value = true
    takenTotalGrams.value = toNumber(input.taken_total_grams)
  }
}

onMounted(() => {
  if (props.correction) prefillFromCorrection()
  else loadBalances()
})

function clearFieldErrors() {
  Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key])
}

function addSource() {
  form.amount_sources.push(makeEmptySource())
}
function removeSource(index: number) {
  form.amount_sources.splice(index, 1)
}

const sourceTotal = computed(() => form.amount_sources.reduce((sum, s) => sum + (s.amount ?? 0), 0))
const sourceTotalMatches = computed(
  () => Math.round(sourceTotal.value * 100) === Math.round((form.total_cash ?? 0) * 100),
)

const sourcesCashTotal = computed(() =>
  form.amount_sources
    .filter((s) => s.source === 'CASH_ON_HAND')
    .reduce((sum, s) => sum + (s.amount ?? 0), 0),
)
const sourcesBankTotal = computed(() =>
  form.amount_sources.filter((s) => s.source === 'BANK').reduce((sum, s) => sum + (s.amount ?? 0), 0),
)
const cashMoving = computed(
  () => form.type === 'HEAD' && form.amnt_transfer_to_head && sourceTotal.value > 0,
)

const headCbCash = computed(() => (cashMoving.value ? headBalance.cash - sourcesCashTotal.value : null))
const headCbRtgs = computed(() => (cashMoving.value ? headBalance.rtgs - sourcesBankTotal.value : null))
const headCbGrams = computed(() =>
  form.type === 'HEAD' && totalGrams.value !== null ? headBalance.grams + totalGrams.value : null,
)
const headCbPurity = computed(() =>
  form.type === 'HEAD' && purity.value !== null ? headBalance.purity + purity.value : null,
)

const customerCbCash = computed(() =>
  cashMoving.value ? customerBalance.cash + sourcesCashTotal.value : null,
)
const customerCbRtgs = computed(() =>
  cashMoving.value ? customerBalance.rtgs + sourcesBankTotal.value : null,
)
const customerCbGrams = computed(() =>
  form.type === 'HEAD' && totalGrams.value !== null ? customerBalance.grams - totalGrams.value : null,
)
const customerCbPurity = computed(() =>
  form.type === 'HEAD' && purity.value !== null ? customerBalance.purity - purity.value : null,
)

function validate(): boolean {
  clearFieldErrors()
  formError.value = ''

  if (form.item_id === null) fieldErrors.item_id = 'Item is required.'
  if (form.total_cash === null || form.total_cash < 0) {
    fieldErrors.total_cash = 'Total cash is required.'
  }
  if (form.touch === null || form.touch < 0 || form.touch > 100) {
    fieldErrors.touch = 'Touch is required (0–100).'
  }
  if (form.per_gram_cash === null || form.per_gram_cash < 0) {
    fieldErrors.per_gram_cash = 'Per-gram cash is required.'
  }
  if (purity.value === null) {
    fieldErrors.purity = 'Purity could not be calculated — check total cash and per-gram cash.'
  }
  if (totalGrams.value === null) {
    fieldErrors.total_grams = 'Total grams could not be calculated — check purity and touch.'
  }

  const oversized = images.value.find((f) => f.size > 5 * 1024 * 1024)
  if (oversized) {
    fieldErrors.images = `${oversized.name} is over 5 MB — remove it or use a smaller image.`
  }

  if (form.amnt_transfer_to_head) {
    form.amount_sources.forEach((source, index) => {
      if (source.amount === null || source.amount < 0.01) {
        fieldErrors[`amount_sources.${index}.amount`] = `Row ${index + 1}: amount is required (min 0.01).`
      }
      if (source.source === 'BANK' && source.bank_id === null) {
        fieldErrors[`amount_sources.${index}.bank_id`] = `Row ${index + 1}: select a bank.`
      }
    })
    if (!sourceTotalMatches.value) {
      fieldErrors.amount_sources_total =
        `Payment sources total (${sourceTotal.value.toFixed(2)}) must equal total cash (${(form.total_cash ?? 0).toFixed(2)}).`
    }
  }

  const firstError = Object.values(fieldErrors)[0]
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
    const values = {
      type: form.type,
      head_id: props.headId,
      customer_id: props.customerId,
      item_id: form.item_id,
      total_grams: totalGrams.value,
      touch: form.touch,
      per_gram_cash: form.per_gram_cash,
      purity: purity.value,
      total_cash: form.total_cash,
      taken_total_cash: takenTotalCash.value,
      taken_total_grams: takenTotalGrams.value,
      taken_purity: takenPurity.value,
      amnt_transfer_to_head: form.amnt_transfer_to_head,
      remarks: form.remarks,
      retailer_id: form.retailer_id,
      amount_sources: form.amount_sources.map((s) => ({ ...s })),
    }
    if (props.correction) {
      await purchaseGoldApi.correct(props.correction.goldEntryId, values)
      toastStore.show(`Purchase Gold entry #${props.correction.goldEntryId} corrected.`, 'success')
    } else {
      await purchaseGoldApi.create(values, images.value)
      toastStore.show('Purchase Gold transaction saved successfully.', 'success')
    }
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
      formError.value = 'Failed to save Purchase Gold transaction.'
      toastStore.show('Failed to save Purchase Gold transaction.', 'error')
    }
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <BaseModal
    :title="correction ? `Correct Purchase Gold #${correction.goldEntryId}` : 'Purchase Gold'"
    @close="emit('close')"
  >
    <p
      v-if="formError"
      class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      {{ formError }}
    </p>

    <!-- Legacy: "NIHAA(MITHUN) to GOWTHAM :" — the head pays, the customer gives the gold. -->
    <p class="text-center text-base font-medium text-slate-900" data-testid="pg-parties">
      {{ headName }} to {{ customerName }} :
    </p>

    <p
      v-if="correction"
      class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"
    >
      {{ CORRECTION_NOTE }}
    </p>

    <PartyBalanceCards
      v-else
      :left-label="headName"
      :left-ob-cash="headBalance.cash"
      :left-ob-rtgs="headBalance.rtgs"
      :left-cb-cash="headCbCash"
      :left-cb-rtgs="headCbRtgs"
      :left-ob-grams="headBalance.grams"
      :left-ob-purity="headBalance.purity"
      :left-cb-grams="headCbGrams"
      :left-cb-purity="headCbPurity"
      :right-label="customerName"
      :right-ob-cash="customerBalance.cash"
      :right-ob-rtgs="customerBalance.rtgs"
      :right-cb-cash="customerCbCash"
      :right-cb-rtgs="customerCbRtgs"
      :right-ob-grams="customerBalance.grams"
      :right-ob-purity="customerBalance.purity"
      :right-cb-grams="customerCbGrams"
      :right-cb-purity="customerCbPurity"
      :right-category="customerCategory"
      :is-loading="isLoadingBalance"
      cash-label="Cash"
      rtgs-label="RTGS"
    />

    <form class="flex flex-col gap-4" @submit.prevent="handleSubmit">
      <!-- Pairs side by side, single fields full width, in the legacy order. -->
      <div class="grid gap-x-6 gap-y-3 sm:grid-cols-2">
        <BaseInput
          id="total_cash"
          :model-value="form.total_cash === null ? '' : String(form.total_cash)"
          label="Total Cash"
          type="number"
          step="0.001"
          required
          size="sm"
          :error="fieldErrors.total_cash"
          @update:model-value="(v) => (form.total_cash = v === '' ? null : Number(v))"
        />
        <BaseInput
          id="taken_total_cash"
          :model-value="takenTotalCash === null ? '' : String(takenTotalCash)"
          label="Taken"
          type="number"
          step="0.001"
          size="sm"
          @update:model-value="
            (v) => {
              takenTotalCashTouched = true
              takenTotalCash = v === '' ? null : Number(v)
            }
          "
        />

        <div class="sm:col-span-2">
          <BaseSwitch
            id="amnt_transfer_to_head"
            v-model="form.amnt_transfer_to_head"
            label="Amount Given To Purchaser"
            size="sm"
            :disabled="!!correction"
          />
        </div>

        <div class="sm:col-span-2">
          <BaseInput
            id="per_gram_cash"
            :model-value="form.per_gram_cash === null ? '' : String(form.per_gram_cash)"
            label="Per Gram Cash"
            type="number"
            step="0.001"
            required
            size="sm"
            :error="fieldErrors.per_gram_cash"
            @update:model-value="(v) => (form.per_gram_cash = v === '' ? null : Number(v))"
          />
        </div>

        <!-- Worked out: Total Cash ÷ Per Gram Cash. -->
        <BaseInput
          id="purity"
          :model-value="purity === null ? '' : String(purity)"
          label="Purity"
          type="number"
          readonly
          size="sm"
          :error="fieldErrors.purity"
        />
        <BaseInput
          id="taken_purity"
          :model-value="takenPurity === null ? '' : String(takenPurity)"
          label="Taken Purity"
          type="number"
          step="0.001"
          size="sm"
          @update:model-value="
            (v) => {
              takenPurityTouched = true
              takenPurity = v === '' ? null : Number(v)
            }
          "
        />

        <div class="sm:col-span-2">
          <BaseInput
            id="touch"
            :model-value="form.touch === null ? '' : String(form.touch)"
            label="Touch"
            type="number"
            step="0.001"
            required
            size="sm"
            :error="fieldErrors.touch"
            @update:model-value="(v) => (form.touch = v === '' ? null : Number(v))"
          />
        </div>

        <!-- Worked out: Purity × 100 ÷ Touch. -->
        <BaseInput
          id="total_grams"
          :model-value="totalGrams === null ? '' : String(totalGrams)"
          label="Grams"
          type="number"
          readonly
          size="sm"
          :error="fieldErrors.total_grams"
        />
        <BaseInput
          id="taken_total_grams"
          :model-value="takenTotalGrams === null ? '' : String(takenTotalGrams)"
          label="Taken Grams"
          type="number"
          step="0.001"
          size="sm"
          @update:model-value="
            (v) => {
              takenTotalGramsTouched = true
              takenTotalGrams = v === '' ? null : Number(v)
            }
          "
        />
      </div>

      <div v-if="!correction">
        <BaseFileInput
          id="images"
          v-model="images"
          label="Photos"
          hint="JPG, PNG, or WEBP, up to 5 MB each."
        />
        <p v-if="fieldErrors.images" class="mt-2 text-sm text-red-600">{{ fieldErrors.images }}</p>
      </div>

      <BaseSelect
        id="item_id"
        :model-value="form.item_id"
        label="Item"
        required
        size="sm"
        placeholder="Choose Item"
        :options="itemOptions"
        :reload="reloadItems"
        :disabled="!!correction"
        :error="fieldErrors.item_id"
        @update:model-value="(v) => (form.item_id = v as number | null)"
      />

      <section v-if="form.amnt_transfer_to_head" aria-labelledby="pg-sources-heading">
        <h3 id="pg-sources-heading" class="mb-2 text-base font-medium text-slate-900">Amount Sources</h3>
        <div class="overflow-x-auto rounded-lg border border-slate-200">
          <table class="w-full min-w-[36rem] text-sm" data-testid="pg-sources">
            <thead class="bg-slate-50 text-left text-xs font-semibold text-slate-600">
              <tr>
                <th class="w-12 px-3 py-2"><span class="sr-only">Remove</span></th>
                <th class="w-16 px-3 py-2">S.No.</th>
                <th class="px-3 py-2">Source</th>
                <th class="px-3 py-2">Bank</th>
                <th class="px-3 py-2">Amount</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="(source, index) in form.amount_sources" :key="index" class="align-top">
                <td class="px-3 py-2">
                  <button
                    type="button"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md bg-red-600 text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-40"
                    :aria-label="`Remove source ${index + 1}`"
                    :disabled="form.amount_sources.length === 1"
                    @click="removeSource(index)"
                  >
                    <Minus class="h-4 w-4" />
                  </button>
                </td>
                <td class="px-3 py-2 pt-3 tabular-nums text-slate-700">{{ index + 1 }}</td>
                <td class="relative px-3 py-2">
                  <label :for="`source_${index}`" class="sr-only">Source, row {{ index + 1 }}</label>
                  <BaseSelect
                    :id="`source_${index}`"
                    :model-value="source.source"
                    size="sm"
                    :options="sourceTypeOptions"
                    clear-to="CASH_ON_HAND"
                    @update:model-value="(v) => (source.source = v as CashTxnSourceType)"
                  />
                </td>
                <td class="relative px-3 py-2">
                  <label :for="`source_bank_${index}`" class="sr-only">Bank, row {{ index + 1 }}</label>
                  <!-- Only a Bank source takes a bank (the payload drops it otherwise). -->
                  <BaseSelect
                    :id="`source_bank_${index}`"
                    :model-value="source.source === 'BANK' ? source.bank_id : null"
                    size="sm"
                    placeholder="Choose Bank"
                    :options="bankOptions"
                    :reload="reloadBanks"
                    :disabled="source.source !== 'BANK'"
                    :error="fieldErrors[`amount_sources.${index}.bank_id`]"
                    @update:model-value="(v) => (source.bank_id = v as number | null)"
                  />
                </td>
                <td class="px-3 py-2">
                  <BaseInput
                    :id="`source_amount_${index}`"
                    :model-value="source.amount === null ? '' : String(source.amount)"
                    type="number"
                    step="0.001"
                    size="sm"
                    :aria-label="`Amount, row ${index + 1}`"
                    :error="fieldErrors[`amount_sources.${index}.amount`]"
                    @update:model-value="(v) => (source.amount = v === '' ? null : Number(v))"
                  />
                </td>
              </tr>
            </tbody>
            <tfoot class="border-t border-slate-200 bg-slate-50">
              <tr>
                <td class="px-3 py-2">
                  <button
                    type="button"
                    class="inline-flex h-7 w-7 items-center justify-center rounded-md bg-emerald-700 text-white hover:bg-emerald-800"
                    aria-label="Add source"
                    @click="addSource"
                  >
                    <Plus class="h-4 w-4" />
                  </button>
                </td>
                <!-- The sources must add up to Total Cash (checked on Save). -->
                <td
                  colspan="4"
                  class="px-3 py-2 text-right text-xs tabular-nums"
                  :class="sourceTotalMatches ? 'text-emerald-700' : 'text-amber-700'"
                  data-testid="pg-sources-total"
                >
                  Sources total {{ sourceTotal.toFixed(2) }} of Total Cash {{ (form.total_cash ?? 0).toFixed(2) }}
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>

      <div class="flex items-center justify-between gap-3 border-t border-slate-200 pt-4">
        <BaseButton variant="secondary" type="button" @click="emit('close')">Close</BaseButton>
        <BaseButton type="submit" :disabled="isSaving">
          {{ isSaving ? 'Saving…' : correction ? 'Save correction' : 'Save' }}
        </BaseButton>
      </div>
    </form>
  </BaseModal>
</template>
