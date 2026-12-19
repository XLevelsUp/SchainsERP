<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import BaseFileInput from '@/components/ui/BaseFileInput.vue'
import BaseSwitch from '@/components/ui/BaseSwitch.vue'
import CameraCapture from '@/components/ui/CameraCapture.vue'
import PartyBalanceCards from './PartyBalanceCards.vue'
import { AlertCircle, ArrowRight, Camera, X } from 'lucide-vue-next'
import { cashTxnDetailsApi } from '@/lib/cashTxnDetailsApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { cashCategoriesApi } from '@/lib/cashCategoriesApi'
import { sourceTypeOptions } from '@/lib/cashTxnOptions'
import { balanceAfter, REMAINDER_MAX } from '@/lib/cashPay'
import { ApiError } from '@/lib/api'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { BankDetail, CashCategory, CashTxnPostFormValues, CashTxnSourceType } from '@/types'

/*
|--------------------------------------------------------------------------
| Cash In / Out — targets postIncome/postExpense (StoreCashTxnDetailRequest)
|--------------------------------------------------------------------------
| OUT: head pays the user (sender=head, recipient=user).
| IN: the user pays the head (sender=user, recipient=head).
|
| Pay (OUT) is laid out as the legacy "Add Expense" dialog (2026-12-19):
| "HEAD to USER :", the two balance tables, then one field per row:
| Category, Amount, Source Type, Amount Transfer From Head, Remarks, Photos
| (drop zone + Browse), Take Photo (live camera), Remainder At, Remainder;
| Close left, Save right.
|  - Amount Transfer From Head No: Source Type is hidden and the amount is
|    only recorded; no balance moves (CB = OB). Reports count it like any
|    Pay.
|  - Remainder / Remainder At are saved on the entry and as a note in the
|    signed-in user's Reminders.
| Receive (IN) keeps its earlier layout until its legacy screen comes.
|--------------------------------------------------------------------------
*/

const props = defineProps<{
  headId: number
  headName: string
  userId: number
  userName: string
  direction: 'in' | 'out'
  banks: BankDetail[]
  reloadBanks?: () => unknown
}>()

const emit = defineEmits<{ close: []; saved: [] }>()

const auth = useAuthStore()
const toastStore = useToastStore()

const isPay = props.direction === 'out'

// Computed so a reload of `banks` in the parent reaches the dropdown.
const bankOptions = computed(() =>
  props.banks.map((b) => ({
    value: b.bank_id,
    label: b.account_name || `#${b.bank_id}`,
  })),
)

// sender = who pays, recipient = who receives.
const senderId = props.direction === 'out' ? props.headId : props.userId
const recipientId = props.direction === 'out' ? props.userId : props.headId
const senderName = props.direction === 'out' ? props.headName : props.userName
const recipientName = props.direction === 'out' ? props.userName : props.headName

const isLoadingBalances = ref(true)
const senderBalance = reactive({ cash: 0, rtgs: 0 })
const recipientBalance = reactive({ cash: 0, rtgs: 0 })

async function loadBalances() {
  isLoadingBalances.value = true
  try {
    const [senderRes, recipientRes] = await Promise.all([
      userDetailsApi.get(senderId),
      userDetailsApi.get(recipientId),
    ])
    senderBalance.cash = senderRes.user.rak_cash_balance
    senderBalance.rtgs = senderRes.user.rak_rtgs_balance
    recipientBalance.cash = recipientRes.user.rak_cash_balance
    recipientBalance.rtgs = recipientRes.user.rak_rtgs_balance
  } catch {
    // Non-fatal — the form still works without the balance preview.
  } finally {
    isLoadingBalances.value = false
  }
}

onMounted(loadBalances)

// Categories aren't filtered by direction (category_type isn't validated
// against the transaction direction server-side) — showing every active
// category avoids hiding one the user legitimately wants.
const categories = ref<CashCategory[]>([])
// Also the Category dropdown's reload button, which surfaces a failure itself.
async function reloadCategories() {
  categories.value = (await cashCategoriesApi.list()).filter((c) => c.is_active)
}
async function loadCategories() {
  try {
    await reloadCategories()
  } catch {
    // Non-fatal — the form still works with category left unset.
  }
}
onMounted(loadCategories)

const categoryOptions = computed(() =>
  categories.value.map((c) => ({
    value: c.category_id,
    label: c.category_type ? `${c.category_name} (${c.category_type})` : c.category_name,
  })),
)

const form = reactive<CashTxnPostFormValues>({
  sender_id: senderId,
  recipient_id: recipientId,
  category_id: null,
  amount: null,
  payment_method: 'CASH_ON_HAND',
  bank_account_id: null,
  remarks: '',
  images: [],
  // Pay only: Receive sends neither (lib/cashTxnDetailsApi.ts).
  amnt_transfer_from_head: isPay ? true : undefined,
  remainder: '',
  remainder_at: '',
})

// "Amount Transfer From Head" No: the amount is only recorded.
const recordOnly = computed(() => isPay && form.amnt_transfer_from_head === false)

// CB (closing balance) preview — mirrors CashTxnDetailService::storeIncome/
// storeExpense exactly (lib/cashPay.ts): CASH_ON_HAND moves the Hand Cash
// column only, BANK the RTGS Cash column only; sender always loses what
// recipient gains, and a record-only Pay moves nothing. Null (shown as "—")
// until there's an amount to compute from.
const senderCb = computed(() =>
  balanceAfter(senderBalance, form.amount, form.payment_method, -1, !recordOnly.value),
)
const recipientCb = computed(() =>
  balanceAfter(recipientBalance, form.amount, form.payment_method, 1, !recordOnly.value),
)

// Which balance column the pending amount will move — drives the
// highlight in PartyBalanceCards so the operator can see the affected
// column before submitting. None when the amount is only recorded.
const activeBalanceColumn = computed(() => {
  if (recordOnly.value) return null
  return form.payment_method === 'CASH_ON_HAND' ? 'cash' : 'rtgs'
})

const directionBadgeClass = props.direction === 'out' ? 'bg-red-600' : 'bg-emerald-600'
const directionBadgeText = props.direction === 'out' ? 'PAY' : 'RECEIVE'

const fieldErrors = reactive<Record<string, string>>({})
const formError = ref('')
const isSaving = ref(false)

// Take Photo: the live camera panel, under the button.
const isCameraOpen = ref(false)
function addPhoto(file: File) {
  form.images = [...form.images, file]
}

function clearFieldErrors() {
  Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key])
}

function validate(): boolean {
  clearFieldErrors()
  formError.value = ''

  if (form.amount === null || Number.isNaN(form.amount) || form.amount <= 0) {
    fieldErrors.amount = 'Amount must be greater than 0.'
  }
  if (!recordOnly.value && form.payment_method === 'BANK' && form.bank_account_id === null) {
    fieldErrors.bank_account_id = 'Select a bank account.'
  }
  if ((form.remainder ?? '').trim().length > REMAINDER_MAX) {
    fieldErrors.remainder = `Remainder must be ${REMAINDER_MAX} characters or fewer.`
  }

  const oversized = form.images.find((f) => f.size > 5 * 1024 * 1024)
  if (oversized) {
    fieldErrors.images = `${oversized.name} is over 5 MB — remove it or use a smaller image.`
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
    const actingUserId = auth.user?.user_id ?? 1
    if (props.direction === 'in') {
      await cashTxnDetailsApi.postIncome(form, actingUserId)
    } else {
      await cashTxnDetailsApi.postExpense(form, actingUserId)
    }
    toastStore.show(
      props.direction === 'in'
        ? 'Cash in recorded successfully.'
        : recordOnly.value
          ? 'Expense recorded. No balance moved (Amount Transfer From Head: No).'
          : 'Cash out recorded successfully.',
      'success',
    )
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
      formError.value = 'Failed to record transaction.'
      toastStore.show('Failed to record transaction.', 'error')
    }
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <BaseModal
    :title="isPay ? 'Add Expense' : 'Add Income (Receive)'"
    :badge="isPay ? undefined : directionBadgeText"
    :badge-class="directionBadgeClass"
    :max-width="isPay ? 'max-w-4xl' : undefined"
    @close="emit('close')"
  >
    <p
      v-if="formError"
      class="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
      <span>{{ formError }}</span>
    </p>

    <!-- Pay: the legacy "Add Expense" dialog, field for field. -->
    <template v-if="isPay">
      <p class="text-center text-sm font-medium text-slate-800" data-testid="pay-parties">
        {{ senderName }} to {{ recipientName }} :
      </p>

      <PartyBalanceCards
        :left-label="senderName"
        :left-ob-cash="senderBalance.cash"
        :left-ob-rtgs="senderBalance.rtgs"
        :left-cb-cash="senderCb?.cash ?? null"
        :left-cb-rtgs="senderCb?.rtgs ?? null"
        :right-label="recipientName"
        :right-ob-cash="recipientBalance.cash"
        :right-ob-rtgs="recipientBalance.rtgs"
        :right-cb-cash="recipientCb?.cash ?? null"
        :right-cb-rtgs="recipientCb?.rtgs ?? null"
        :is-loading="isLoadingBalances"
        :active-column="activeBalanceColumn"
      />

      <form class="flex flex-col gap-4" @submit.prevent="handleSubmit">
        <BaseSelect
          id="category_id"
          :model-value="form.category_id"
          label="Category"
          size="sm"
          placeholder="Choose Category"
          :options="categoryOptions"
          :reload="reloadCategories"
          @update:model-value="(v) => (form.category_id = v as number | null)"
        />

        <BaseInput
          id="amount"
          :model-value="form.amount === null ? '' : String(form.amount)"
          label="Amount"
          type="number"
          step="0.001"
          required
          size="sm"
          class="font-semibold tabular-nums"
          :error="fieldErrors.amount"
          @update:model-value="(v) => (form.amount = v === '' ? null : Number(v))"
        />

        <!-- Hidden with Amount Transfer From Head No: the amount has no source then. -->
        <template v-if="!recordOnly">
          <BaseSelect
            id="payment_method"
            :model-value="form.payment_method"
            label="Source Type"
            required
            size="sm"
            :options="sourceTypeOptions"
            clear-to="CASH_ON_HAND"
            @update:model-value="(v) => (form.payment_method = v as CashTxnSourceType)"
          />
          <BaseSelect
            v-if="form.payment_method === 'BANK'"
            id="bank_account_id"
            :model-value="form.bank_account_id"
            label="Bank account"
            required
            size="sm"
            placeholder="Select a bank…"
            :options="bankOptions"
            :reload="reloadBanks"
            :error="fieldErrors.bank_account_id"
            @update:model-value="(v) => (form.bank_account_id = v as number | null)"
          />
        </template>

        <div class="flex flex-wrap items-end gap-x-4 gap-y-1">
          <BaseSwitch
            id="amnt_transfer_from_head"
            :model-value="form.amnt_transfer_from_head ?? true"
            label="Amount Transfer From Head"
            size="sm"
            @update:model-value="(v) => (form.amnt_transfer_from_head = v)"
          />
          <p v-if="recordOnly" class="pb-2 text-xs text-slate-500" data-testid="pay-record-only">
            The amount is only recorded: no balance moves.
          </p>
        </div>

        <BaseTextarea id="remarks" v-model="form.remarks" label="Remarks" size="sm" :rows="2" />

        <div>
          <BaseFileInput
            id="images"
            v-model="form.images"
            label="Photos"
            drop-text="Drag & drop files here …"
            browse-bar
          />
          <p v-if="fieldErrors.images" class="mt-2 text-sm text-red-600">{{ fieldErrors.images }}</p>
        </div>

        <div class="flex flex-col items-start gap-2">
          <BaseButton
            type="button"
            variant="secondary"
            size="sm"
            :icon="Camera"
            :aria-expanded="isCameraOpen"
            @click="isCameraOpen = !isCameraOpen"
          >
            Take Photo
          </BaseButton>
          <CameraCapture
            v-if="isCameraOpen"
            class="self-stretch"
            @captured="addPhoto"
            @close="isCameraOpen = false"
          />
        </div>

        <div class="flex items-end gap-2">
          <div class="flex-1">
            <BaseInput
              id="remainder_at"
              :model-value="form.remainder_at ?? ''"
              label="Remainder At"
              type="date"
              size="sm"
              :error="fieldErrors.remainder_at"
              @update:model-value="(v) => (form.remainder_at = v)"
            />
          </div>
          <button
            v-if="form.remainder_at"
            type="button"
            class="mb-px inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md border border-slate-300 text-slate-500 hover:bg-slate-100 hover:text-slate-700"
            aria-label="Clear Remainder At"
            title="Clear"
            @click="form.remainder_at = ''"
          >
            <X class="h-4 w-4" />
          </button>
        </div>

        <BaseTextarea
          id="remainder"
          :model-value="form.remainder ?? ''"
          label="Remainder"
          size="sm"
          :rows="2"
          :maxlength="REMAINDER_MAX"
          :error="fieldErrors.remainder"
          @update:model-value="(v) => (form.remainder = v)"
        />

        <div class="flex items-center justify-between border-t border-slate-200 pt-4">
          <BaseButton variant="secondary" type="button" @click="emit('close')">Close</BaseButton>
          <BaseButton type="submit" :disabled="isSaving">
            {{ isSaving ? 'Saving…' : 'Save' }}
          </BaseButton>
        </div>
      </form>
    </template>

    <!-- Receive: unchanged until its legacy screen comes. -->
    <template v-else>
      <div class="flex items-center justify-center gap-2 text-sm">
        <span class="rounded-full bg-slate-100 px-3 py-1 font-medium text-slate-700">{{ senderName }}</span>
        <ArrowRight class="h-4 w-4 shrink-0 text-slate-400" />
        <span class="rounded-full bg-slate-100 px-3 py-1 font-medium text-slate-700">{{ recipientName }}</span>
      </div>

      <div>
        <p class="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">Balances</p>
        <PartyBalanceCards
          :left-label="senderName"
          :left-ob-cash="senderBalance.cash"
          :left-ob-rtgs="senderBalance.rtgs"
          :left-cb-cash="senderCb?.cash ?? null"
          :left-cb-rtgs="senderCb?.rtgs ?? null"
          :right-label="recipientName"
          :right-ob-cash="recipientBalance.cash"
          :right-ob-rtgs="recipientBalance.rtgs"
          :right-cb-cash="recipientCb?.cash ?? null"
          :right-cb-rtgs="recipientCb?.rtgs ?? null"
          :is-loading="isLoadingBalances"
          :active-column="activeBalanceColumn"
        />
      </div>

      <form class="flex flex-col gap-4" @submit.prevent="handleSubmit">
        <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Transaction Details</p>

        <div class="grid gap-3 sm:grid-cols-2">
          <BaseSelect
            id="category_id"
            :model-value="form.category_id"
            label="Category"
            size="sm"
            placeholder="No category"
            :options="categoryOptions"
            :reload="reloadCategories"
            @update:model-value="(v) => (form.category_id = v as number | null)"
          />
          <BaseInput
            id="amount"
            :model-value="form.amount === null ? '' : String(form.amount)"
            label="Amount"
            type="number"
            step="0.001"
            required
            size="sm"
            class="font-semibold tabular-nums"
            :error="fieldErrors.amount"
            @update:model-value="(v) => (form.amount = v === '' ? null : Number(v))"
          />
        </div>
        <p class="-mt-2 text-xs text-slate-500">
          Every active category is listed regardless of type — the backend doesn't check that a
          category matches Pay vs. Receive, so a mismatched pick won't be caught here.
        </p>

        <div class="grid gap-3 sm:grid-cols-2">
          <BaseSelect
            id="payment_method"
            :model-value="form.payment_method"
            label="Source type"
            required
            size="sm"
            :options="sourceTypeOptions"
            @update:model-value="(v) => (form.payment_method = v as CashTxnSourceType)"
          />
          <BaseSelect
            v-if="form.payment_method === 'BANK'"
            id="bank_account_id"
            :model-value="form.bank_account_id"
            label="Bank account"
            required
            size="sm"
            placeholder="Select a bank…"
            :options="bankOptions"
            :reload="reloadBanks"
            :error="fieldErrors.bank_account_id"
            @update:model-value="(v) => (form.bank_account_id = v as number | null)"
          />
        </div>

        <BaseTextarea id="remarks" v-model="form.remarks" label="Remarks" size="sm" :rows="2" />

        <div>
          <BaseFileInput
            id="images"
            v-model="form.images"
            label="Receipt images"
            hint="JPG, PNG, or WEBP, up to 5 MB each."
          />
          <p v-if="fieldErrors.images" class="mt-2 text-sm text-red-600">{{ fieldErrors.images }}</p>
        </div>

        <div class="flex items-center gap-3 border-t border-slate-200 pt-4">
          <BaseButton type="submit" :disabled="isSaving">
            {{ isSaving ? 'Saving…' : 'Save' }}
          </BaseButton>
          <BaseButton variant="secondary" type="button" @click="emit('close')">Close</BaseButton>
        </div>
      </form>
    </template>
  </BaseModal>
</template>
