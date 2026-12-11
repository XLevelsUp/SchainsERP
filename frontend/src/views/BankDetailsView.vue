<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import SpecialPasswordDialog from '@/admin/components/SpecialPasswordDialog.vue'
import { LOGIN_PASSWORD_PROMPT, useConfirmedDelete } from '@/lib/confirmDelete'
import { computed, onMounted, reactive, ref } from 'vue'
import { Search, Plus, Pencil, Trash2, X, RefreshCw } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseCheckbox from '@/components/ui/BaseCheckbox.vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import DataTable from '@/components/ui/DataTable.vue'
import { useTableColumns } from '@/lib/useTableColumns'
import { bankDetailsApi } from '@/lib/bankDetailsApi'
import { ApiError } from '@/lib/api'
import { formatDateTime } from '@/lib/date'
import type { BankDetail, BankDetailFormValues, DataTableColumn } from '@/types'

const banks = ref<BankDetail[]>([])
const isLoading = ref(false)
const loadError = ref('')
const searchQuery = ref('')

const columns: DataTableColumn<BankDetail>[] = [
  { key: 'account_name', label: 'Bank', locked: true },
  { key: 'ledger_balance', label: 'Ledger balance' },
  { key: 'is_active', label: 'Status' },
  { key: 'created_at', label: 'Added' },
  { key: 'bank_id', label: '', pinned: 'end' },
]
const tableColumns = useTableColumns('bank-details', columns)

async function loadBanks() {
  isLoading.value = true
  loadError.value = ''
  try {
    banks.value = await bankDetailsApi.list()
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load banks.'
  } finally {
    isLoading.value = false
  }
}

onMounted(loadBanks)

const filteredBanks = computed(() => {
  const query = searchQuery.value.trim().toLowerCase()
  if (!query) return banks.value
  return banks.value.filter((b) => b.account_name.toLowerCase().includes(query))
})

const emptyForm: BankDetailFormValues = {
  account_name: '',
  ledger_balance: 0,
  is_active: true,
}

const isFormOpen = ref(false)
const editingId = ref<number | null>(null)
const form = reactive<BankDetailFormValues>({ ...emptyForm })
const formError = ref('')
const isSaving = ref(false)

function openCreateForm() {
  editingId.value = null
  Object.assign(form, emptyForm)
  formError.value = ''
  isFormOpen.value = true
}

function openEditForm(bank: BankDetail) {
  editingId.value = bank.bank_id
  Object.assign(form, {
    account_name: bank.account_name,
    ledger_balance: bank.ledger_balance,
    is_active: bank.is_active,
  })
  formError.value = ''
  isFormOpen.value = true
}

function closeForm() {
  isFormOpen.value = false
}

async function handleSubmit() {
  if (!form.account_name.trim()) {
    formError.value = 'Bank name is required.'
    return
  }

  isSaving.value = true
  formError.value = ''
  try {
    if (editingId.value !== null) {
      await bankDetailsApi.update(editingId.value, { ...form })
    } else {
      await bankDetailsApi.create({ ...form })
    }
    isFormOpen.value = false
    await loadBanks()
  } catch (err) {
    formError.value = err instanceof ApiError ? err.message : 'Failed to save bank.'
  } finally {
    isSaving.value = false
  }
}

const deletion = useConfirmedDelete<BankDetail>({
  run: async (row, password) => {
    await bankDetailsApi.remove(row.bank_id, password)
    await loadBanks()
  },
  onError: (err) => {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to delete bank.'
  },
})

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader title="Bank Details" description="Manage bank accounts used in cash transactions.">
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="loadBanks">Refresh</BaseButton>
        <BaseButton :icon="Plus" @click="openCreateForm">New bank</BaseButton>
      </template>
    </PageHeader>

    <BaseCard v-if="isFormOpen" class="mb-3">
      <div class="mb-3 flex items-center justify-between">
        <h2 class="text-sm font-semibold text-slate-900">
          {{ editingId !== null ? 'Edit bank' : 'New bank' }}
        </h2>
        <button
          type="button"
          class="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
          aria-label="Close form"
          @click="closeForm"
        >
          <X class="h-4 w-4" />
        </button>
      </div>

      <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="handleSubmit">
        <BaseInput
          id="account_name"
          v-model="form.account_name"
          label="Bank name"
          placeholder="HDFC Bank"
          required
          maxlength="150"
          :error="formError"
        />
        <BaseInput
          id="ledger_balance"
          :model-value="form.ledger_balance === null ? '' : String(form.ledger_balance)"
          label="Ledger balance"
          type="number"
          step="0.001"
          @update:model-value="(v) => (form.ledger_balance = v === '' ? null : Number(v))"
        />

        <BaseCheckbox v-model="form.is_active" label="Active" class="sm:col-span-2" />

        <div class="flex items-center gap-3 sm:col-span-2">
          <BaseButton type="submit" :disabled="isSaving">
            {{ isSaving ? 'Saving…' : editingId !== null ? 'Save changes' : 'Create bank' }}
          </BaseButton>
          <BaseButton variant="secondary" type="button" @click="closeForm">Cancel</BaseButton>
        </div>
      </form>
    </BaseCard>

    <div class="mb-3 flex items-center gap-2">
      <BaseInput
        v-model="searchQuery"
        type="search"
        :icon="Search"
        placeholder="Search banks…"
        aria-label="Search banks"
        class="w-full max-w-xs"
      />
    </div>

    <div
      v-if="loadError"
      class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      {{ loadError }}
    </div>

    <div
      v-if="isLoading && !banks.length"
      class="rounded-lg border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
    >
      Loading banks…
    </div>

    <LoadingOverlay v-else :loading="isLoading">
    <div class="mb-2 flex justify-end">
      <ColumnPicker :table="tableColumns" />
    </div>
    <DataTable
      :columns="tableColumns.columns"
      :rows="filteredBanks"
      empty-message="No banks yet. Add your first one to get started."
    >
      <template #ledger_balance="{ value }">{{ Number(value).toLocaleString() }}</template>

      <template #is_active="{ value }">
        <span
          class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium"
          :class="value ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'"
        >
          {{ value ? 'Active' : 'Inactive' }}
        </span>
      </template>

      <template #created_at="{ value }">{{ value ? formatDateTime(value as string) : '—' }}</template>

      <template #bank_id="{ row }">
        <div class="flex items-center justify-end gap-1">
          <button
            type="button"
            class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
            aria-label="Edit bank"
            @click="openEditForm(row as BankDetail)"
          >
            <Pencil class="h-4 w-4" />
          </button>
          <button
            type="button"
            class="rounded-md p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600"
            aria-label="Delete bank"
            @click="deletion.ask(row as BankDetail)"
          >
            <Trash2 class="h-4 w-4" />
          </button>
        </div>
      </template>
    </DataTable>
    </LoadingOverlay>

    <SpecialPasswordDialog
      v-if="deletion.target"
      v-bind="LOGIN_PASSWORD_PROMPT"
      title="Delete bank"
      :message="`Delete ${deletion.target.account_name}?`"
      confirm-label="Delete"
      destructive
      :submitting="deletion.submitting"
      :error="deletion.error"
      @confirm="deletion.confirm"
      @cancel="deletion.cancel"
    />
  </div>
</template>
