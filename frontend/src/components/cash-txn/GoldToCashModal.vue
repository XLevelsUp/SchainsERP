<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import PartyBalanceCards from './PartyBalanceCards.vue'
import AmountSourcesTable from './AmountSourcesTable.vue'
import { goldToCashApi } from '@/lib/goldToCashApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { amountSourcesMatch, amountSourcesTotal, emptyAmountSource } from '@/lib/amountSources'
import { ApiError } from '@/lib/api'
import { CORRECTION_NOTE, toNumber, toSourceInputs } from '@/lib/goldCorrection'
import { useToastStore } from '@/stores/toast'
import type { BankDetail, CashToGoldAmountSourceInput, CategoryName, GoldCorrection } from '@/types'

/*
|--------------------------------------------------------------------------
| Gold To Cash modal — customer gives gold, head gives cash
|--------------------------------------------------------------------------
| Same POST /gold-to-cash flow as the standalone page, minus the head/
| customer pickers — already fixed by the Cash Management hub selection.
| amount_sources is always required here (head always pays out).
|
| Laid out as the legacy "Add Gold To Cash" dialog (2026-12-19): the
| "( Head given cash for return GOLD )" badge, "CUSTOMER to HEAD :", the
| customer's balance table then the head's (Cash / RTGS / Total / Grams /
| Purity), then one field per row: Total Gold, Touch, Purity, Per Gram
| Purity Rate, Total Cash, Remarks; the Amount Sources table; Close left,
| Save right. The legacy dialog has no photo upload, so this one has none
| either (the standalone Gold To Cash page keeps its receipt upload).
|
| With `correction` set, it opens prefilled to correct an existing entry
| (heads only, BACKEND_TODO §17 phase 3): saving reverses the original and
| posts the corrected one. No balance preview (it would show today's
| balances without the original taken off).
|--------------------------------------------------------------------------
*/

const props = defineProps<{
  headId: number
  headName: string
  customerId: number
  customerName: string
  banks: BankDetail[]
  reloadBanks?: () => unknown
  correction?: GoldCorrection
}>()

const emit = defineEmits<{ close: []; saved: [] }>()

const toastStore = useToastStore()

const bankOptions = computed(() =>
  props.banks.map((b) => ({ value: b.bank_id, label: b.account_name || `#${b.bank_id}` })),
)

const form = reactive({
  total_grams: null as number | null,
  touch: 100 as number | null,
  per_gram_cash: null as number | null,
  remarks: '',
  amount_sources: [emptyAmountSource()] as CashToGoldAmountSourceInput[],
})
const fieldErrors = reactive<Record<string, string>>({})
const formError = ref('')
const isSaving = ref(false)

// Purity (pure gold weight) = grams * touch / 100 — matches the legacy
// screen's Total Gold -> Purity flow. Sent to the backend as `total_gold`,
// which StoreGoldToCashRequest documents as being stored in the `purity`
// column; `total_grams` is sent as-is.
const purity = computed(() => {
  if (form.total_grams === null || form.touch === null) return null
  return Number(((form.total_grams * form.touch) / 100).toFixed(4))
})
const totalCash = computed(() => {
  if (purity.value === null || form.per_gram_cash === null) return null
  return Number((purity.value * form.per_gram_cash).toFixed(2))
})

// Balance preview — customer gives gold, head gives cash (see header
// comment), always in that direction; unlike Purchase Gold there's no
// alternate Type here to guess around. Gold moves grams/purity 1:1 with
// total_grams/purity; cash always moves (payment sources are required,
// no toggle), split across Hand Cash/RTGS by each source's type.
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
  form.total_grams = toNumber(input.total_grams)
  form.touch = toNumber(input.touch)
  form.per_gram_cash = toNumber(input.per_gram_cash)
  form.remarks = input.remarks ?? ''
  form.amount_sources = toSourceInputs(input)
}

onMounted(() => {
  if (props.correction) prefillFromCorrection()
  else loadBalances()
})

function clearFieldErrors() {
  Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key])
}

const sourceTotal = computed(() => amountSourcesTotal(form.amount_sources))
const sourceTotalMatches = computed(() => amountSourcesMatch(form.amount_sources, totalCash.value))

const sourcesCashTotal = computed(() =>
  form.amount_sources
    .filter((s) => s.source === 'CASH_ON_HAND')
    .reduce((sum, s) => sum + (s.amount ?? 0), 0),
)
const sourcesBankTotal = computed(() =>
  form.amount_sources.filter((s) => s.source === 'BANK').reduce((sum, s) => sum + (s.amount ?? 0), 0),
)
const cashMoving = computed(() => sourceTotal.value > 0)

const headCbCash = computed(() => (cashMoving.value ? headBalance.cash - sourcesCashTotal.value : null))
const headCbRtgs = computed(() => (cashMoving.value ? headBalance.rtgs - sourcesBankTotal.value : null))
const headCbGrams = computed(() =>
  form.total_grams !== null ? headBalance.grams + form.total_grams : null,
)
const headCbPurity = computed(() =>
  purity.value !== null ? headBalance.purity + purity.value : null,
)

const customerCbCash = computed(() =>
  cashMoving.value ? customerBalance.cash + sourcesCashTotal.value : null,
)
const customerCbRtgs = computed(() =>
  cashMoving.value ? customerBalance.rtgs + sourcesBankTotal.value : null,
)
const customerCbGrams = computed(() =>
  form.total_grams !== null ? customerBalance.grams - form.total_grams : null,
)
const customerCbPurity = computed(() =>
  purity.value !== null ? customerBalance.purity - purity.value : null,
)

function validate(): boolean {
  clearFieldErrors()
  formError.value = ''

  if (form.total_grams === null || form.total_grams < 0.001) {
    fieldErrors.total_grams = 'Total gold is required (min 0.001).'
  }
  if (form.touch === null || form.touch <= 0 || form.touch > 100) {
    fieldErrors.touch = 'Touch is required (>0–100).'
  }
  if (form.per_gram_cash === null || form.per_gram_cash < 0.01) {
    fieldErrors.per_gram_cash = 'Per-gram cash is required (min 0.01).'
  }
  if (purity.value === null || purity.value < 0.001) {
    fieldErrors.total_gold = 'Purity works out to 0 — check total gold and touch.'
  }
  if (totalCash.value === null || totalCash.value < 0.01) {
    fieldErrors.total_cash = 'Total cash works out to 0 — check purity and per-gram cash.'
  }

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
      `Payment sources total (${sourceTotal.value.toFixed(2)}) must equal total cash (${(totalCash.value ?? 0).toFixed(2)}).`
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
      head_id: props.headId,
      customer_id: props.customerId,
      total_gold: purity.value,
      touch: form.touch,
      total_grams: form.total_grams,
      per_gram_cash: form.per_gram_cash,
      total_cash: totalCash.value,
      remarks: form.remarks,
      retailer_id: null,
      amount_sources: form.amount_sources.map((s) => ({ ...s })),
    }
    if (props.correction) {
      await goldToCashApi.correct(props.correction.goldEntryId, values)
      toastStore.show(`Gold To Cash entry #${props.correction.goldEntryId} corrected.`, 'success')
    } else {
      await goldToCashApi.create(values)
      toastStore.show('Gold To Cash transaction saved successfully.', 'success')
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
      formError.value = 'Failed to save Gold To Cash transaction.'
      toastStore.show('Failed to save Gold To Cash transaction.', 'error')
    }
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <BaseModal
    :title="correction ? `Correct Gold To Cash #${correction.goldEntryId}` : 'Add Gold To Cash'"
    badge="( Head given cash for return GOLD )"
    badge-class="bg-emerald-700"
    @close="emit('close')"
  >
    <p
      v-if="formError"
      class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      {{ formError }}
    </p>

    <p
      v-if="correction"
      class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800"
    >
      {{ CORRECTION_NOTE }}
    </p>

    <p class="text-center text-sm font-medium text-slate-800" data-testid="g2c-parties">
      {{ customerName }} to {{ headName }} :
    </p>

    <PartyBalanceCards
      v-if="!correction"
      :left-label="customerName"
      :left-ob-cash="customerBalance.cash"
      :left-ob-rtgs="customerBalance.rtgs"
      :left-cb-cash="customerCbCash"
      :left-cb-rtgs="customerCbRtgs"
      :left-ob-grams="customerBalance.grams"
      :left-ob-purity="customerBalance.purity"
      :left-cb-grams="customerCbGrams"
      :left-cb-purity="customerCbPurity"
      :left-category="customerCategory"
      :right-label="headName"
      :right-ob-cash="headBalance.cash"
      :right-ob-rtgs="headBalance.rtgs"
      :right-cb-cash="headCbCash"
      :right-cb-rtgs="headCbRtgs"
      :right-ob-grams="headBalance.grams"
      :right-ob-purity="headBalance.purity"
      :right-cb-grams="headCbGrams"
      :right-cb-purity="headCbPurity"
      cash-label="Cash"
      rtgs-label="RTGS"
      :is-loading="isLoadingBalance"
    />

    <form class="flex flex-col gap-4" @submit.prevent="handleSubmit">
      <BaseInput
        id="total_grams"
        :model-value="form.total_grams === null ? '' : String(form.total_grams)"
        label="Total Gold"
        type="number"
        step="0.001"
        required
        size="sm"
        :error="fieldErrors.total_grams"
        @update:model-value="(v) => (form.total_grams = v === '' ? null : Number(v))"
      />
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
      <!-- Total Gold × Touch ÷ 100, worked out as you type. -->
      <BaseInput
        id="total_gold"
        :model-value="purity === null ? '' : String(purity)"
        label="Purity"
        type="number"
        readonly
        size="sm"
        :error="fieldErrors.total_gold"
      />
      <BaseInput
        id="per_gram_cash"
        :model-value="form.per_gram_cash === null ? '' : String(form.per_gram_cash)"
        label="Per Gram Purity Rate"
        type="number"
        step="0.001"
        required
        size="sm"
        :error="fieldErrors.per_gram_cash"
        @update:model-value="(v) => (form.per_gram_cash = v === '' ? null : Number(v))"
      />
      <!-- Purity × Per Gram Purity Rate, worked out as you type. -->
      <BaseInput
        id="total_cash"
        :model-value="totalCash === null ? '' : String(totalCash)"
        label="Total Cash"
        type="number"
        readonly
        size="sm"
        :error="fieldErrors.total_cash"
      />

      <BaseTextarea id="remarks" v-model="form.remarks" label="Remarks" size="sm" :rows="2" />

      <AmountSourcesTable
        v-model="form.amount_sources"
        :bank-options="bankOptions"
        :reload-banks="reloadBanks"
        :errors="fieldErrors"
        :total-cash="totalCash"
      />

      <div class="flex items-center justify-between border-t border-slate-200 pt-4">
        <BaseButton variant="secondary" type="button" @click="emit('close')">Close</BaseButton>
        <BaseButton type="submit" :disabled="isSaving">
          {{ isSaving ? 'Saving…' : correction ? 'Save correction' : 'Save' }}
        </BaseButton>
      </div>
    </form>
  </BaseModal>
</template>
