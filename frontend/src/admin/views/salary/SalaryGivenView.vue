<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { computed, onMounted, reactive, ref } from 'vue'
import { Download, Eye, Plus, RefreshCw } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import DataTable from '@/components/ui/DataTable.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import CompanyLocked from '@/components/company/CompanyLocked.vue'
import SpecialPasswordDialog from '../../components/SpecialPasswordDialog.vue'
import ListPager from '../../components/salary/ListPager.vue'
import { usePaging } from '../../lib/paging'
import { salaryApi } from '../../lib/salaryApi'
import { ApiError } from '@/lib/api'
import { specialPasswordMessage, useCompanyLoad } from '@/lib/companyPassword'
import { formatDateOnly, formatDateTime, todayDateInputValue } from '@/lib/date'
import { downloadCsv } from '@/lib/rolesHistory'
import {
  SALARY_GIVEN_COLUMNS,
  defaultGivenFilters,
  filterGiven,
  formatRupees,
  givenCsv,
  sourceLabel,
  sumRupees,
} from '@/lib/salary'
import { useTableColumns } from '@/lib/useTableColumns'
import { useToastStore } from '@/stores/toast'
import type { SalaryGiven, SalaryGivenResult, SalaryPerson } from '@/types'

/*
|--------------------------------------------------------------------------
| Salary Given Details (2026-12-10, the legacy screen) — console only
|--------------------------------------------------------------------------
| What each salary person was paid. A Cash Out to a salary person (Cash
| Management's Pay, the Stocks page's Cash Out) adds its row by itself,
| linked to the cash entry, and editing that entry keeps the row in step.
| "New payment" records one by hand: no cash moves (agreed).
|
| Every load needs the special password; the list comes whole, so filters
| and pages don't ask again. View only, no edit or delete, as in the legacy
| screen (cash entries can't be deleted either).
|--------------------------------------------------------------------------
*/

const toast = useToastStore()
const PAGE_TITLE = 'Salary Given Details'

const data = reactive<SalaryGivenResult>({ given: [], employees: [] })
const { result, isLoading, loadError, prompt, promptError, requestLoad, confirm, cancel } = useCompanyLoad<SalaryGivenResult>({
  fetch: (specialPassword) => salaryApi.listGiven(specialPassword),
  onLoaded: (loaded) => Object.assign(data, loaded),
})

function personLabel(p: SalaryPerson): string {
  return p.is_active ? p.name : `${p.name} (inactive)`
}
const employeeOptions = computed(() =>
  [...data.employees]
    .sort((a, b) => Number(b.is_active) - Number(a.is_active) || a.name.localeCompare(b.name))
    .map((p) => ({ value: p.user_id, label: personLabel(p) })),
)
const filterEmployeeOptions = computed(() => [{ value: '' as const, label: 'All employees' }, ...employeeOptions.value])

// ---- list ----------------------------------------------------------------------------

const filters = reactive(defaultGivenFilters())
const filtered = computed(() => filterGiven(data.given, filters))
const filteredTotal = computed(() => sumRupees(filtered.value.map((g) => g.amount)))
const isFiltered = computed(() => JSON.stringify(filters) !== JSON.stringify(defaultGivenFilters()))
function clearFilters() {
  Object.assign(filters, defaultGivenFilters())
}

const paging = usePaging(filtered, () => ({ ...filters }))
const { page, showAll, lastPage, offset, pageRows, rangeTo } = paging
const tableColumns = useTableColumns('salary-given', SALARY_GIVEN_COLUMNS)

function exportCsv() {
  downloadCsv(givenCsv(filtered.value, tableColumns.customKeys), `salary-given-${todayDateInputValue()}.csv`)
}

// ---- record a payment by hand ---------------------------------------------------------

const isFormOpen = ref(false)
const form = reactive({ employee_id: null as number | null, given_date: '', amount: '', remarks: '' })
const fieldErrors = reactive<Record<string, string>>({})
const formError = ref('')
const isSaving = ref(false)

function clearErrors() {
  Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key])
  formError.value = ''
}

function openCreate() {
  Object.assign(form, { employee_id: null, given_date: todayDateInputValue(), amount: '', remarks: '' })
  clearErrors()
  isFormOpen.value = true
}

function validate(): boolean {
  clearErrors()
  if (form.employee_id === null) fieldErrors.employee_id = 'Choose a salary person.'
  if (!form.given_date) fieldErrors.given_date = 'Date is required.'
  const amount = form.amount.trim()
  if (!/^\d+(\.\d{1,2})?$/.test(amount) || Number(amount) <= 0) fieldErrors.amount = 'Amount must be more than 0, in rupees with up to 2 decimals.'
  if (form.remarks.length > 500) fieldErrors.remarks = 'Remarks must be 500 characters or fewer.'
  return Object.keys(fieldErrors).length === 0
}

async function handleSave() {
  if (isSaving.value || !validate()) return
  isSaving.value = true
  try {
    const saved = await salaryApi.createGiven({
      employee_id: form.employee_id!,
      given_date: form.given_date,
      amount: form.amount.trim(),
      remarks: form.remarks.trim(),
    })
    data.given = [saved, ...data.given].sort((a, b) => b.given_date.localeCompare(a.given_date) || b.given_id - a.given_id)
    isFormOpen.value = false
    toast.show(`Payment of ₹${formatRupees(saved.amount)} recorded for ${saved.employee_name ?? 'the employee'}.`, 'success')
  } catch (err) {
    if (err instanceof ApiError) {
      formError.value = err.message
      for (const [key, messages] of Object.entries(err.errors ?? {})) fieldErrors[key] = messages[0] ?? ''
    } else {
      formError.value = 'Failed to record the payment.'
    }
  } finally {
    isSaving.value = false
  }
}

const viewing = ref<SalaryGiven | null>(null)

onMounted(() => requestLoad())

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader title="Salary Given Details" description="What each salary person was paid. Cash Out to a salary person is added here by itself.">
      <template #actions>
        <BaseButton variant="secondary" class="shrink-0" :icon="Download" :disabled="!result || !filtered.length" @click="exportCsv">
          Export
        </BaseButton>
        <BaseButton variant="secondary" class="shrink-0" :icon="RefreshCw" :loading="isLoading" @click="requestLoad()">
          Refresh
        </BaseButton>
        <BaseButton class="shrink-0 whitespace-nowrap" :icon="Plus" :disabled="!result" @click="openCreate">
          New payment
        </BaseButton>
      </template>
    </PageHeader>

    <p v-if="loadError" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ loadError }}</p>

    <CompanyLocked v-if="!result" :page-title="PAGE_TITLE" :loading="isLoading" :prompting="!!prompt" @ask="requestLoad()" />

    <template v-else>
      <div class="mb-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <BaseSelect v-model="filters.employee_id" size="sm" aria-label="Filter by employee" :options="filterEmployeeOptions" />
        <BaseInput v-model="filters.from_date" type="date" size="sm" clearable aria-label="Date from" title="Date from" />
        <BaseInput v-model="filters.to_date" type="date" size="sm" clearable aria-label="Date to" title="Date to" />
        <BaseInput v-model="filters.amount" type="search" size="sm" inputmode="decimal" placeholder="Amount…" aria-label="Filter by amount" />
        <BaseInput v-model="filters.remarks" type="search" size="sm" placeholder="Remarks…" aria-label="Filter by remarks" />
        <div class="flex items-center">
          <BaseButton variant="secondary" type="button" @click="clearFilters">Clear</BaseButton>
        </div>
      </div>

      <LoadingOverlay :loading="isLoading">
        <div class="mb-2 flex items-center justify-between gap-3">
          <p class="text-sm text-slate-600" data-testid="sg-total">
            Total given <span class="font-figure font-semibold text-slate-900 tabular-nums">₹{{ formatRupees(filteredTotal) }}</span>
            <span class="text-slate-400"> · {{ filtered.length }} payment{{ filtered.length === 1 ? '' : 's' }}</span>
          </p>
          <ColumnPicker :table="tableColumns" />
        </div>
        <DataTable
          :columns="tableColumns.columns"
          :rows="pageRows"
          size="sm"
          :empty-message="isFiltered ? 'No payments match these filters.' : 'No payments yet.'"
        >
          <template #employee_name="{ value }">
            <span class="font-medium text-slate-900">{{ value ?? '—' }}</span>
          </template>
          <template #given_date="{ row }">
            <span class="whitespace-nowrap tabular-nums">{{ formatDateOnly(row.given_date) }}</span>
          </template>
          <template #amount="{ row }">
            <span class="block text-right font-figure font-semibold text-slate-900 tabular-nums">{{ formatRupees(row.amount) }}</span>
          </template>
          <template #remarks="{ value }">
            <span class="block max-w-[18rem] truncate text-slate-700 print:max-w-none print:whitespace-normal" :title="(value as string) || undefined">{{ value || '—' }}</span>
          </template>
          <template #source="{ row }">
            <span
              class="rounded px-1.5 py-0.5 text-xs font-medium whitespace-nowrap"
              :class="row.source === 'CASH' ? 'bg-sky-50 text-sky-700' : 'bg-slate-100 text-slate-600'"
            >{{ sourceLabel(row) }}</span>
          </template>
          <template #given_id="{ row }">
            <div class="flex items-center justify-end gap-1">
              <button type="button" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700" :aria-label="`View the payment to ${row.employee_name}`" @click="viewing = row">
                <Eye class="h-4 w-4" />
              </button>
            </div>
          </template>
        </DataTable>
      </LoadingOverlay>

      <ListPager
        v-model:page="page"
        v-model:show-all="showAll"
        :total="filtered.length"
        :offset="offset"
        :range-to="rangeTo"
        :last-page="lastPage"
        :page-size="paging.pageSize"
        noun="items"
      />
    </template>

    <!-- Record a payment -->
    <BaseModal v-if="isFormOpen" title="New payment" max-width="max-w-lg" @close="isFormOpen = false">
      <form class="grid gap-3 sm:grid-cols-2" novalidate @submit.prevent="handleSave">
        <div class="sm:col-span-2">
          <BaseSelect
            id="sg_employee"
            v-model="form.employee_id"
            label="Employee"
            required
            placeholder="Select employee…"
            :options="employeeOptions"
            :error="fieldErrors.employee_id"
          />
        </div>
        <BaseInput id="sg_date" v-model="form.given_date" label="Date" type="date" required :error="fieldErrors.given_date" />
        <BaseInput id="sg_amount" v-model="form.amount" label="Amount (₹)" inputmode="decimal" required :error="fieldErrors.amount" />
        <div class="sm:col-span-2">
          <BaseTextarea id="sg_remarks" v-model="form.remarks" label="Remarks" :rows="2" :error="fieldErrors.remarks" />
        </div>
        <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 sm:col-span-2">
          This only records the payment; no cash or bank balance moves. A payment made through Cash Management is added here by itself, so don't enter it again.
        </p>
        <p v-if="formError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 sm:col-span-2">{{ formError }}</p>
        <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-4 sm:col-span-2">
          <BaseButton variant="secondary" type="button" :disabled="isSaving" @click="isFormOpen = false">Close</BaseButton>
          <BaseButton type="submit" :disabled="isSaving">{{ isSaving ? 'Saving…' : 'Save' }}</BaseButton>
        </div>
      </form>
    </BaseModal>

    <!-- View -->
    <BaseModal v-if="viewing" :title="viewing.employee_name ?? 'Payment'" max-width="max-w-md" @close="viewing = null">
      <dl class="grid grid-cols-[9rem_1fr] gap-x-4 gap-y-3 text-sm">
        <dt class="text-slate-500">Date</dt>
        <dd class="text-slate-900 tabular-nums">{{ formatDateOnly(viewing.given_date) }}</dd>
        <dt class="text-slate-500">Amount</dt>
        <dd class="font-figure font-semibold text-slate-900 tabular-nums">₹{{ formatRupees(viewing.amount) }}</dd>
        <dt class="text-slate-500">Remarks</dt>
        <dd class="text-slate-900">{{ viewing.remarks || '—' }}</dd>
        <dt class="text-slate-500">Source</dt>
        <dd class="text-slate-900">{{ viewing.source === 'CASH' ? `Cash Out, cash entry #${viewing.cash_txn_id ?? '—'}` : 'Entered in Salary Given Details' }}</dd>
        <dt class="text-slate-500">Entered by</dt>
        <dd class="text-slate-900">{{ viewing.added_by_name ?? '—' }}</dd>
        <dt class="text-slate-500">Entered</dt>
        <dd class="text-slate-900">{{ formatDateTime(viewing.created_at) }}</dd>
      </dl>
      <div class="flex justify-end border-t border-slate-200 pt-4">
        <BaseButton variant="secondary" @click="viewing = null">Close</BaseButton>
      </div>
    </BaseModal>

    <SpecialPasswordDialog
      v-if="prompt"
      :title="PAGE_TITLE"
      :message="specialPasswordMessage(PAGE_TITLE, true)"
      confirm-label="Load"
      :submitting="isLoading"
      :error="promptError"
      @confirm="confirm"
      @cancel="cancel"
    />
  </div>
</template>
