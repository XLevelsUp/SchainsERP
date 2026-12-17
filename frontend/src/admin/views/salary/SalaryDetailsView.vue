<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { Download, Eye, Plus, Printer, RefreshCw, Trash2 } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import DataTable from '@/components/ui/DataTable.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import CompanyLocked from '@/components/company/CompanyLocked.vue'
import SpecialPasswordDialog from '../../components/SpecialPasswordDialog.vue'
import ListPager from '../../components/salary/ListPager.vue'
import SalarySlip from '../../components/salary/SalarySlip.vue'
import { adminApi } from '../../lib/adminApi'
import { usePaging } from '../../lib/paging'
import { salaryApi, salaryDeletes } from '../../lib/salaryApi'
import { wholeRupees, wholeRupeesInput } from '../../lib/userForm'
import { ApiError } from '@/lib/api'
import { useCompanyName } from '@/lib/companyName'
import { specialPasswordMessage, useCompanyLoad } from '@/lib/companyPassword'
import { useConfirmedDelete } from '@/lib/confirmDelete'
import { formatDateOnly, formatDateTime, todayDateInputValue } from '@/lib/date'
import { downloadCsv } from '@/lib/rolesHistory'
import {
  MAX_PERIOD_DAYS,
  SALARY_DETAIL_COLUMNS,
  defaultDetailFilters,
  defaultSalaryHead,
  detailsCsv,
  filterDetails,
  formatRupees,
  salaryPreview,
  sumRupees,
  totalFormula,
} from '@/lib/salary'
import { useTableColumns } from '@/lib/useTableColumns'
import { useToastStore } from '@/stores/toast'
import type { SalaryDetail, SalaryDetailsResult, SalaryPerson } from '@/types'

/*
|--------------------------------------------------------------------------
| Salary Details (2026-12-10, the legacy screen) — console only
|--------------------------------------------------------------------------
| One row per pay period: a salary person, a Salary Type (a salary
| component), From / To Date, working and leave days, the per-day salary and
| the total ("30 × 951 = 28,530"). Rules (agreed, App\Support\SalaryRules):
| Sundays are always paid, so leave falls only on other days; working days =
| days in the period − leave; total = working days × per day. The per-day
| salary starts as the person's (monthly basic ÷ 30.5) and can be changed for
| this period; the server works the figures out again on save.
|
| Every load needs the special password (opening, Refresh); the list comes
| whole, so filters and pages don't ask again. Actions: Print (salary slip),
| View, Delete (special password). No edit, as in the legacy screen: delete
| and enter the period again. One person can't have the same type twice
| for the same days.
|
| Cash Management link (2026-12-17): the form also takes a Head (the
| company), starting on the person's first head (Head lists). Saving writes a cash
| entry, IN from the person to that head for the total, and takes the total
| off the person's cash balance (what the company owes them) until it's
| paid with a Cash Out. A period with that entry can't be deleted (agreed),
| so its Delete is hidden; older periods without one keep it.
|--------------------------------------------------------------------------
*/

const toast = useToastStore()
const PAGE_TITLE = 'Salary Details'
const companyName = useCompanyName(adminApi)

const data = reactive<SalaryDetailsResult>({ details: [], employees: [], components: [], heads: [] })
const { result, isLoading, loadError, prompt, promptError, requestLoad, confirm, cancel } = useCompanyLoad<SalaryDetailsResult>({
  fetch: (specialPassword) => salaryApi.listDetails(specialPassword),
  onLoaded: (loaded) => Object.assign(data, loaded),
})

// ---- options ----------------------------------------------------------------------

function personLabel(p: SalaryPerson): string {
  return p.is_active ? p.name : `${p.name} (inactive)`
}
// Active people first, then switched-off ones (their final pay may still be due).
const employeeOptions = computed(() =>
  [...data.employees]
    .sort((a, b) => Number(b.is_active) - Number(a.is_active) || a.name.localeCompare(b.name))
    .map((p) => ({ value: p.user_id, label: personLabel(p) })),
)
const filterEmployeeOptions = computed(() => [{ value: '' as const, label: 'All employees' }, ...employeeOptions.value])
const filterTypeOptions = computed(() => [
  { value: '' as const, label: 'All types' },
  ...data.components.map((c) => ({ value: c.component_id, label: c.is_active ? c.component_name : `${c.component_name} (inactive)` })),
])
const formTypeOptions = computed(() =>
  data.components.filter((c) => c.is_active).map((c) => ({ value: c.component_id, label: c.component_name })),
)
const headOptions = computed(() => data.heads.map((h) => ({ value: h.user_id, label: h.name })))

// ---- list ------------------------------------------------------------------------------

const filters = reactive(defaultDetailFilters())
const filtered = computed(() => filterDetails(data.details, filters))
const filteredTotal = computed(() => sumRupees(filtered.value.map((d) => d.total_salary)))
const isFiltered = computed(() => JSON.stringify(filters) !== JSON.stringify(defaultDetailFilters()))
function clearFilters() {
  Object.assign(filters, defaultDetailFilters())
}

const paging = usePaging(filtered, () => ({ ...filters }))
const { page, showAll, lastPage, offset, pageRows, rangeTo } = paging
const tableColumns = useTableColumns('salary-details', SALARY_DETAIL_COLUMNS)

function exportCsv() {
  downloadCsv(detailsCsv(filtered.value, tableColumns.customKeys), `salary-details-${todayDateInputValue()}.csv`)
}

// ---- create --------------------------------------------------------------------------

function firstOfMonth(): string {
  return `${todayDateInputValue().slice(0, 8)}01`
}

const isFormOpen = ref(false)
const form = reactive({
  employee_id: null as number | null,
  head_id: null as number | null,
  salary_component_id: null as number | null,
  from_date: '',
  to_date: '',
  leave_days: '0',
  per_day_salary: '',
})
const fieldErrors = reactive<Record<string, string>>({})
const formError = ref('')
const isSaving = ref(false)

const selectedPerson = computed(() => data.employees.find((p) => p.user_id === form.employee_id) ?? null)
const selectedHead = computed(() => data.heads.find((h) => h.user_id === form.head_id) ?? null)

// Picking a person fills in their per-day salary and their head (Head
// lists); both can still be changed.
watch(
  () => form.employee_id,
  () => {
    if (!selectedPerson.value) return
    form.per_day_salary = String(selectedPerson.value.per_day_salary)
    form.head_id = defaultSalaryHead(selectedPerson.value, data.heads) ?? form.head_id
  },
)

const preview = computed(() =>
  salaryPreview(form.from_date, form.to_date, Number(form.leave_days || 0), Number(wholeRupees(form.per_day_salary) || 0)),
)

function clearErrors() {
  Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key])
  formError.value = ''
}

function openCreate() {
  const basic = data.components.find((c) => c.is_active && c.component_name === 'BASIC SALARY')
  Object.assign(form, {
    employee_id: null,
    head_id: null,
    salary_component_id: basic?.component_id ?? null,
    from_date: firstOfMonth(),
    to_date: todayDateInputValue(),
    leave_days: '0',
    per_day_salary: '',
  })
  clearErrors()
  isFormOpen.value = true
}

function validate(): boolean {
  clearErrors()
  if (form.employee_id === null) fieldErrors.employee_id = 'Choose a salary person.'
  if (form.head_id === null) fieldErrors.head_id = 'Choose the head that pays this salary.'
  if (form.salary_component_id === null) fieldErrors.salary_component_id = 'Choose a salary type.'
  if (!form.from_date) fieldErrors.from_date = 'From Date is required.'
  if (!form.to_date) fieldErrors.to_date = 'To Date is required.'
  else if (form.from_date && form.to_date < form.from_date) fieldErrors.to_date = 'To Date must be on or after From Date.'
  else if (preview.value && preview.value.calendarDays > MAX_PERIOD_DAYS) {
    fieldErrors.to_date = `A salary period can be at most ${MAX_PERIOD_DAYS} days.`
  }
  const leave = form.leave_days.trim() === '' ? 0 : Number(form.leave_days)
  if (!Number.isInteger(leave) || leave < 0) fieldErrors.leave_days = 'Leave days must be a whole number, 0 or more.'
  else if (preview.value && leave > preview.value.leaveableDays) {
    fieldErrors.leave_days = `At most ${preview.value.leaveableDays}: the days in this period that aren't Sundays (Sundays are always paid).`
  }
  form.per_day_salary = wholeRupees(form.per_day_salary)
  if (form.per_day_salary.trim() === '') fieldErrors.per_day_salary = 'Per day salary is required.'
  return Object.keys(fieldErrors).length === 0
}

async function handleSave() {
  if (isSaving.value || !validate()) return
  isSaving.value = true
  try {
    const saved = await salaryApi.createDetail({
      employee_id: form.employee_id!,
      head_id: form.head_id!,
      salary_component_id: form.salary_component_id!,
      from_date: form.from_date,
      to_date: form.to_date,
      leave_days: form.leave_days.trim() === '' ? 0 : Number(form.leave_days),
      per_day_salary: Number(form.per_day_salary),
    })
    data.details = [saved, ...data.details].sort(
      (a, b) => b.from_date.localeCompare(a.from_date) || b.salary_id - a.salary_id,
    )
    isFormOpen.value = false
    toast.show(
      `Salary saved for ${saved.employee_name ?? 'the employee'}: ₹${formatRupees(saved.total_salary)}, now in ${saved.head_name ?? 'the head'}'s Cash Management.`,
      'success',
    )
  } catch (err) {
    if (err instanceof ApiError) {
      formError.value = err.message
      for (const [key, messages] of Object.entries(err.errors ?? {})) fieldErrors[key] = messages[0] ?? ''
    } else {
      formError.value = 'Failed to save the salary details.'
    }
  } finally {
    isSaving.value = false
  }
}

// ---- view / print / delete ----------------------------------------------------------

const viewing = ref<SalaryDetail | null>(null)
const slip = ref<SalaryDetail | null>(null)
const PRINT_CLASS = 'printing-salary-slip'

async function printSlip(row: SalaryDetail) {
  slip.value = row
  document.body.classList.add(PRINT_CLASS)
  await nextTick()
  // afterprint, not a synchronous cleanup: print() returns at once in some browsers.
  window.addEventListener('afterprint', () => document.body.classList.remove(PRINT_CLASS), { once: true })
  window.print()
}

const deletion = useConfirmedDelete<SalaryDetail>({
  run: async (row, specialPassword) => {
    await salaryDeletes(specialPassword).removeDetail(row.salary_id)
    data.details = data.details.filter((d) => d.salary_id !== row.salary_id)
    toast.show('Salary details deleted.', 'success')
  },
  onError: (err) => toast.show(err instanceof ApiError ? err.message : 'Failed to delete the salary details.', 'error'),
})

onMounted(() => requestLoad())

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader title="Salary Details" description="Each salary person's pay periods: working days × per day salary. Sundays are paid days.">
      <template #actions>
        <BaseButton variant="secondary" class="shrink-0" :icon="Download" :disabled="!result || !filtered.length" @click="exportCsv">
          Export
        </BaseButton>
        <BaseButton variant="secondary" class="shrink-0" :icon="RefreshCw" :loading="isLoading" @click="requestLoad()">
          Refresh
        </BaseButton>
        <BaseButton class="shrink-0 whitespace-nowrap" :icon="Plus" :disabled="!result" @click="openCreate">
          New salary
        </BaseButton>
      </template>
    </PageHeader>

    <p v-if="loadError" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ loadError }}</p>

    <CompanyLocked v-if="!result" :page-title="PAGE_TITLE" :loading="isLoading" :prompting="!!prompt" @ask="requestLoad()" />

    <template v-else>
      <div class="mb-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <BaseSelect v-model="filters.employee_id" size="sm" aria-label="Filter by employee" :options="filterEmployeeOptions" />
        <BaseSelect v-model="filters.salary_component_id" size="sm" aria-label="Filter by salary type" :options="filterTypeOptions" />
        <BaseInput v-model="filters.from_date" type="date" size="sm" clearable aria-label="From Date on or after" title="From Date on or after" />
        <BaseInput v-model="filters.to_date" type="date" size="sm" clearable aria-label="To Date on or before" title="To Date on or before" />
        <BaseInput v-model="filters.working_days" type="search" size="sm" inputmode="numeric" placeholder="Working days…" aria-label="Filter by working days" />
        <BaseInput v-model="filters.leave_days" type="search" size="sm" inputmode="numeric" placeholder="Leave days…" aria-label="Filter by leave days" />
        <BaseInput v-model="filters.per_day_salary" type="search" size="sm" inputmode="numeric" placeholder="Per day salary…" aria-label="Filter by per day salary" />
        <div class="flex items-center gap-2">
          <BaseInput v-model="filters.total_salary" class="flex-1" type="search" size="sm" inputmode="numeric" placeholder="Total salary…" aria-label="Filter by total salary" />
          <BaseButton variant="secondary" type="button" @click="clearFilters">Clear</BaseButton>
        </div>
      </div>

      <LoadingOverlay :loading="isLoading">
        <div class="mb-2 flex items-center justify-between gap-3">
          <p class="text-sm text-slate-600" data-testid="sd-total">
            Total salary <span class="font-figure font-semibold text-slate-900 tabular-nums">₹{{ formatRupees(filteredTotal) }}</span>
            <span class="text-slate-400"> · {{ filtered.length }} period{{ filtered.length === 1 ? '' : 's' }}</span>
          </p>
          <ColumnPicker :table="tableColumns" />
        </div>
        <DataTable
          :columns="tableColumns.columns"
          :rows="pageRows"
          size="sm"
          :empty-message="isFiltered ? 'No salary periods match these filters.' : 'No salary periods yet. Add the first one.'"
        >
          <template #employee_name="{ value }">
            <span class="font-medium text-slate-900">{{ value ?? '—' }}</span>
          </template>
          <template #head_name="{ value }">
            <span :class="value ? 'text-slate-900' : 'text-slate-400'">{{ value ?? '—' }}</span>
          </template>
          <template #from_date="{ row }">
            <span class="whitespace-nowrap tabular-nums">{{ formatDateOnly(row.from_date) }}</span>
          </template>
          <template #to_date="{ row }">
            <span class="whitespace-nowrap tabular-nums">{{ formatDateOnly(row.to_date) }}</span>
          </template>
          <template #working_days="{ row }">
            <span class="block text-right font-figure tabular-nums">{{ row.working_days }}</span>
          </template>
          <template #leave_days="{ row }">
            <span class="block text-right font-figure tabular-nums" :class="row.leave_days ? 'text-amber-700' : 'text-slate-500'">{{ row.leave_days }}</span>
          </template>
          <template #per_day_salary="{ row }">
            <span class="block text-right font-figure tabular-nums">{{ formatRupees(row.per_day_salary) }}</span>
          </template>
          <template #total_salary="{ row }">
            <span class="block text-right font-figure whitespace-nowrap tabular-nums">
              <span class="text-slate-500">{{ row.working_days }} × {{ formatRupees(row.per_day_salary) }} = </span>
              <span class="font-semibold text-slate-900">{{ formatRupees(row.total_salary) }}</span>
            </span>
          </template>
          <template #salary_id="{ row }">
            <div class="flex items-center justify-end gap-1">
              <button type="button" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700" :aria-label="`Print the salary slip of ${row.employee_name}`" @click="printSlip(row)">
                <Printer class="h-4 w-4" />
              </button>
              <button type="button" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700" :aria-label="`View the salary of ${row.employee_name}`" @click="viewing = row">
                <Eye class="h-4 w-4" />
              </button>
              <!-- A period already in Cash Management can't be deleted (2026-12-17). -->
              <button v-if="!row.cash_txn_id" type="button" class="rounded-md p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600" :aria-label="`Delete the salary of ${row.employee_name}`" @click="deletion.ask(row)">
                <Trash2 class="h-4 w-4" />
              </button>
              <span v-else class="inline-block w-7" aria-hidden="true" />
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

    <!-- New salary period -->
    <BaseModal v-if="isFormOpen" title="New salary" max-width="max-w-2xl" @close="isFormOpen = false">
      <form class="grid gap-3 sm:grid-cols-2" novalidate @submit.prevent="handleSave">
        <BaseSelect
          id="sd_employee"
          v-model="form.employee_id"
          label="Employee"
          required
          placeholder="Select employee…"
          :options="employeeOptions"
          :error="fieldErrors.employee_id"
        />
        <BaseSelect
          id="sd_head"
          v-model="form.head_id"
          label="Head"
          required
          placeholder="Select head…"
          :options="headOptions"
          :error="fieldErrors.head_id"
        />
        <BaseSelect
          id="sd_type"
          v-model="form.salary_component_id"
          label="Salary type"
          required
          placeholder="Select type…"
          :options="formTypeOptions"
          :error="fieldErrors.salary_component_id"
        />
        <BaseInput id="sd_from" v-model="form.from_date" label="From date" type="date" required :error="fieldErrors.from_date" />
        <BaseInput id="sd_to" v-model="form.to_date" label="To date" type="date" required :error="fieldErrors.to_date" />
        <BaseInput id="sd_leave" v-model="form.leave_days" label="No of leave days" inputmode="numeric" :sanitize="(v: string) => v.replace(/\D/g, '')" :error="fieldErrors.leave_days" />
        <div>
          <BaseInput
            id="sd_per_day"
            v-model="form.per_day_salary"
            label="Per day salary (₹)"
            inputmode="numeric"
            required
            :sanitize="wholeRupeesInput"
            :error="fieldErrors.per_day_salary"
            @blur="form.per_day_salary = wholeRupees(form.per_day_salary)"
          />
          <p v-if="selectedPerson" class="mt-1 text-xs text-slate-500">
            <template v-if="selectedPerson.monthly_basic_salary">
              {{ selectedPerson.name }}'s basic ₹{{ formatRupees(selectedPerson.monthly_basic_salary) }} ÷ 30.5 = ₹{{ formatRupees(selectedPerson.per_day_salary) }} a day.
            </template>
            <template v-else>{{ selectedPerson.name }}'s per day salary: ₹{{ formatRupees(selectedPerson.per_day_salary) }}.</template>
          </p>
        </div>

        <div class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm sm:col-span-2" data-testid="sd-preview">
          <template v-if="preview">
            <div class="flex flex-wrap gap-x-6 gap-y-1 text-slate-600">
              <span>Days in period <span class="font-figure font-semibold text-slate-900 tabular-nums">{{ preview.calendarDays }}</span></span>
              <span>Leave possible <span class="font-figure font-semibold text-slate-900 tabular-nums">{{ preview.leaveableDays }}</span></span>
              <span>Working days <span class="font-figure font-semibold text-slate-900 tabular-nums">{{ preview.workingDays }}</span></span>
            </div>
            <div class="mt-2 text-base">
              Total salary
              <span class="font-figure font-semibold text-slate-900 tabular-nums">
                {{ preview.workingDays }} × ₹{{ formatRupees(Number(form.per_day_salary || 0)) }} = ₹{{ formatRupees(preview.total) }}
              </span>
            </div>
            <p class="mt-1 text-xs text-slate-500">Sundays are always paid, so leave days can only be the other days.</p>
          </template>
          <span v-else class="text-slate-500">Choose the period's dates to see the working days and total.</span>
        </div>

        <p class="text-xs text-slate-600 sm:col-span-2" data-testid="sd-cash-note">
          Saving puts this salary in Cash Management as <span class="font-medium text-slate-900">IN</span>
          from {{ selectedPerson?.name ?? 'the employee' }} to {{ selectedHead?.name ?? 'the head' }}.
          {{ selectedPerson?.name ?? 'Their' }}{{ selectedPerson ? "'s" : '' }} cash balance goes down by the total until it's paid
          with a Cash Out, and the salary can't be deleted afterwards.
        </p>

        <p v-if="formError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 sm:col-span-2">{{ formError }}</p>
        <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-4 sm:col-span-2">
          <BaseButton variant="secondary" type="button" :disabled="isSaving" @click="isFormOpen = false">Close</BaseButton>
          <BaseButton type="submit" :disabled="isSaving">{{ isSaving ? 'Saving…' : 'Save' }}</BaseButton>
        </div>
      </form>
    </BaseModal>

    <!-- View -->
    <BaseModal v-if="viewing" :title="viewing.employee_name ?? 'Salary details'" max-width="max-w-md" @close="viewing = null">
      <dl class="grid grid-cols-[10rem_1fr] gap-x-4 gap-y-3 text-sm">
        <dt class="text-slate-500">Salary type</dt>
        <dd class="text-slate-900">{{ viewing.salary_type ?? '—' }}</dd>
        <dt class="text-slate-500">Head</dt>
        <dd class="text-slate-900">{{ viewing.head_name ?? '—' }}</dd>
        <dt class="text-slate-500">Cash Management</dt>
        <dd class="text-slate-900">
          <template v-if="viewing.cash_txn_id">IN entry #{{ viewing.cash_txn_id }}</template>
          <span v-else class="text-slate-500">Not linked (saved before 17-Dec-2026)</span>
        </dd>
        <dt class="text-slate-500">Period</dt>
        <dd class="text-slate-900 tabular-nums">{{ formatDateOnly(viewing.from_date) }} to {{ formatDateOnly(viewing.to_date) }}</dd>
        <dt class="text-slate-500">Working days</dt>
        <dd class="font-figure text-slate-900 tabular-nums">{{ viewing.working_days }}</dd>
        <dt class="text-slate-500">Leave days</dt>
        <dd class="font-figure text-slate-900 tabular-nums">{{ viewing.leave_days }}</dd>
        <dt class="text-slate-500">Per day salary</dt>
        <dd class="font-figure text-slate-900 tabular-nums">₹{{ formatRupees(viewing.per_day_salary) }}</dd>
        <dt class="text-slate-500">Total salary</dt>
        <dd class="font-figure font-semibold text-slate-900 tabular-nums">{{ totalFormula(viewing) }}</dd>
        <dt class="text-slate-500">Entered by</dt>
        <dd class="text-slate-900">{{ viewing.added_by_name ?? '—' }}</dd>
        <dt class="text-slate-500">Entered</dt>
        <dd class="text-slate-900">{{ formatDateTime(viewing.created_at) }}</dd>
      </dl>
      <div class="flex justify-end gap-3 border-t border-slate-200 pt-4">
        <BaseButton variant="secondary" @click="viewing = null">Close</BaseButton>
        <BaseButton :icon="Printer" @click="printSlip(viewing)">Print slip</BaseButton>
      </div>
    </BaseModal>

    <SalarySlip v-if="slip" :slip="slip" :company-name="companyName" />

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

    <SpecialPasswordDialog
      v-if="deletion.target"
      title="Delete salary details"
      :message="`Delete ${deletion.target.employee_name ?? 'this'}'s ${deletion.target.salary_type ?? ''} salary for ${formatDateOnly(deletion.target.from_date)} to ${formatDateOnly(deletion.target.to_date)}?`"
      confirm-label="Delete"
      destructive
      :submitting="deletion.submitting"
      :error="deletion.error"
      @confirm="deletion.confirm"
      @cancel="deletion.cancel"
    />
  </div>
</template>
