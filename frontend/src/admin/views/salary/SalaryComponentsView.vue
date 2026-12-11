<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { computed, onMounted, reactive, ref } from 'vue'
import { Check, Download, Eye, Pencil, Plus, RefreshCw, Trash2, X } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCheckbox from '@/components/ui/BaseCheckbox.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import ConfirmPopover from '@/components/ui/ConfirmPopover.vue'
import DataTable from '@/components/ui/DataTable.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import CompanyLocked from '@/components/company/CompanyLocked.vue'
import SpecialPasswordDialog from '../../components/SpecialPasswordDialog.vue'
import ListPager from '../../components/salary/ListPager.vue'
import { usePaging } from '../../lib/paging'
import { salaryApi, salaryDeletes } from '../../lib/salaryApi'
import { ApiError } from '@/lib/api'
import { specialPasswordMessage, useCompanyLoad } from '@/lib/companyPassword'
import { useConfirmedDelete } from '@/lib/confirmDelete'
import { formatDateTime } from '@/lib/date'
import { downloadCsv } from '@/lib/rolesHistory'
import {
  SALARY_COMPONENT_COLUMNS,
  componentsCsv,
  defaultComponentFilters,
  filterComponents,
  formatPercentage,
  type ActiveFilter,
} from '@/lib/salary'
import { useTableColumns } from '@/lib/useTableColumns'
import { useToastStore } from '@/stores/toast'
import type { SalaryComponent, SalaryComponentFormValues } from '@/types'

/*
|--------------------------------------------------------------------------
| Salary Components (2026-12-10, the legacy screen) — console only
|--------------------------------------------------------------------------
| The list Salary Details picks its Salary Type from: name, percentage,
| active. The percentage is stored and shown only (agreed). Every load needs
| the special password (opening, Refresh); saves answer with the saved row,
| so the list updates without asking again. Deleting needs the special
| password and is refused while a salary period uses the component: switch
| it off instead.
|--------------------------------------------------------------------------
*/

const toast = useToastStore()
const PAGE_TITLE = 'Salary Components'

const components = ref<SalaryComponent[]>([])
const { result, isLoading, loadError, prompt, promptError, requestLoad, confirm, cancel } = useCompanyLoad<SalaryComponent[]>({
  fetch: (specialPassword) => salaryApi.listComponents(specialPassword),
  onLoaded: (rows) => (components.value = rows),
})

const filters = reactive(defaultComponentFilters())
const activeOptions: { value: ActiveFilter; label: string }[] = [
  { value: 'yes', label: 'Active' },
  { value: 'no', label: 'Inactive' },
  { value: 'all', label: 'Active and inactive' },
]
const filtered = computed(() => filterComponents(components.value, filters))
const isFiltered = computed(() => !!filters.name.trim() || !!filters.percentage.trim() || filters.active !== 'all')
function clearFilters() {
  Object.assign(filters, defaultComponentFilters())
}

const paging = usePaging(filtered, () => ({ ...filters }))
const { page, showAll, lastPage, offset, pageRows, rangeTo } = paging

const tableColumns = useTableColumns('salary-components', SALARY_COMPONENT_COLUMNS)

function exportCsv() {
  downloadCsv(componentsCsv(filtered.value, tableColumns.customKeys), `salary-components-${new Date().toISOString().slice(0, 10)}.csv`)
}

function replaceRow(saved: SalaryComponent) {
  const index = components.value.findIndex((c) => c.component_id === saved.component_id)
  if (index >= 0) components.value.splice(index, 1, saved)
  else components.value.push(saved)
}

// ---- Is Active from the list -----------------------------------------------------

const togglingId = ref<number | null>(null)
async function toggleActive(row: SalaryComponent) {
  if (togglingId.value !== null) return
  togglingId.value = row.component_id
  try {
    const saved = await salaryApi.updateComponent(row.component_id, { is_active: !row.is_active })
    replaceRow(saved)
    toast.show(`${saved.component_name} switched ${saved.is_active ? 'on' : 'off'}.`, 'success')
  } catch (err) {
    toast.show(err instanceof ApiError ? err.message : 'Failed to update the component.', 'error')
  } finally {
    togglingId.value = null
  }
}

// ---- create / edit -----------------------------------------------------------------

const formTarget = ref<{ id: number | null } | null>(null)
const form = reactive<SalaryComponentFormValues>({ component_name: '', percentage: '', is_active: true })
const fieldErrors = reactive<Record<string, string>>({})
const formError = ref('')
const isSaving = ref(false)

function clearErrors() {
  Object.keys(fieldErrors).forEach((key) => delete fieldErrors[key])
  formError.value = ''
}

function openCreate() {
  Object.assign(form, { component_name: '', percentage: '', is_active: true })
  clearErrors()
  viewing.value = null
  formTarget.value = { id: null }
}

function openEdit(row: SalaryComponent) {
  Object.assign(form, { component_name: row.component_name, percentage: formatPercentage(row.percentage), is_active: row.is_active })
  clearErrors()
  viewing.value = null
  formTarget.value = { id: row.component_id }
}

function validate(): boolean {
  clearErrors()
  const name = form.component_name.trim()
  if (!name) fieldErrors.component_name = 'Component name is required.'
  else if (name.length > 100) fieldErrors.component_name = 'Component name must be 100 characters or fewer.'
  else if (
    components.value.some((c) => c.component_name === name.toUpperCase() && c.component_id !== formTarget.value?.id)
  ) {
    fieldErrors.component_name = 'Another component already has this name.'
  }
  const pct = form.percentage.trim()
  if (!/^\d{1,3}(\.\d{1,2})?$/.test(pct) || Number(pct) > 100) {
    fieldErrors.percentage = 'Percentage must be a number from 0 to 100 with up to 2 decimals.'
  }
  return Object.keys(fieldErrors).length === 0
}

async function handleSave() {
  if (isSaving.value || !formTarget.value || !validate()) return
  isSaving.value = true
  const payload: SalaryComponentFormValues = {
    component_name: form.component_name.trim(),
    percentage: form.percentage.trim(),
    is_active: form.is_active,
  }
  try {
    const id = formTarget.value.id
    const saved = id === null ? await salaryApi.createComponent(payload) : await salaryApi.updateComponent(id, payload)
    replaceRow(saved)
    formTarget.value = null
    toast.show(`${saved.component_name} ${id === null ? 'created' : 'updated'}.`, 'success')
  } catch (err) {
    if (err instanceof ApiError) {
      formError.value = err.message
      for (const [key, messages] of Object.entries(err.errors ?? {})) fieldErrors[key] = messages[0] ?? ''
    } else {
      formError.value = 'Failed to save the component.'
    }
  } finally {
    isSaving.value = false
  }
}

// ---- view / delete -------------------------------------------------------------------

const viewing = ref<SalaryComponent | null>(null)
const deletion = useConfirmedDelete<SalaryComponent>({
  run: async (row, specialPassword) => {
    await salaryDeletes(specialPassword).removeComponent(row.component_id)
    components.value = components.value.filter((c) => c.component_id !== row.component_id)
    toast.show(`${row.component_name} deleted.`, 'success')
  },
  onError: (err) => toast.show(err instanceof ApiError ? err.message : 'Failed to delete the component.', 'error'),
})

onMounted(() => requestLoad())

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader title="Salary Components" description="The salary types Salary Details picks from, with their percentage.">
      <template #actions>
        <BaseButton variant="secondary" class="shrink-0" :icon="Download" :disabled="!result || !filtered.length" @click="exportCsv">
          Export
        </BaseButton>
        <BaseButton variant="secondary" class="shrink-0" :icon="RefreshCw" :loading="isLoading" @click="requestLoad()">
          Refresh
        </BaseButton>
        <BaseButton class="shrink-0 whitespace-nowrap" :icon="Plus" :disabled="!result" @click="openCreate">
          New component
        </BaseButton>
      </template>
    </PageHeader>

    <p v-if="loadError" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{{ loadError }}</p>

    <CompanyLocked v-if="!result" :page-title="PAGE_TITLE" :loading="isLoading" :prompting="!!prompt" @ask="requestLoad()" />

    <template v-else>
      <div class="mb-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <BaseInput v-model="filters.name" type="search" size="sm" placeholder="Component name…" aria-label="Filter by component name" />
        <BaseInput v-model="filters.percentage" type="search" size="sm" inputmode="decimal" placeholder="Percentage…" aria-label="Filter by percentage" />
        <BaseSelect v-model="filters.active" size="sm" aria-label="Filter by Is Active" :options="activeOptions" />
        <div class="flex items-center">
          <BaseButton variant="secondary" type="button" @click="clearFilters">Clear</BaseButton>
        </div>
      </div>

      <LoadingOverlay :loading="isLoading">
        <div class="mb-2 flex justify-end">
          <ColumnPicker :table="tableColumns" />
        </div>
        <DataTable
          :columns="tableColumns.columns"
          :rows="pageRows"
          size="sm"
          :empty-message="isFiltered ? 'No components match these filters.' : 'No components yet. Add the first one.'"
        >
          <template #component_name="{ value }">
            <span class="font-medium text-slate-900">{{ value }}</span>
          </template>
          <template #percentage="{ row }">
            <span class="block text-right font-figure tabular-nums">{{ formatPercentage(row.percentage) }}%</span>
          </template>
          <template #is_active="{ row }">
            <ConfirmPopover
              :message="`${row.is_active ? 'Switch off' : 'Switch on'} ${row.component_name}?`"
              :confirm-label="row.is_active ? 'Switch off' : 'Switch on'"
              @confirm="toggleActive(row)"
            >
              <template #default="{ toggle }">
                <button
                  type="button"
                  class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-xs font-medium disabled:opacity-50"
                  :class="row.is_active ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' : 'bg-red-50 text-red-600 hover:bg-red-100'"
                  :disabled="togglingId === row.component_id"
                  :aria-label="`Is Active for ${row.component_name}: ${row.is_active ? 'Active' : 'Inactive'}`"
                  @click="toggle"
                >
                  <Check v-if="row.is_active" class="h-3.5 w-3.5" aria-hidden="true" />
                  <X v-else class="h-3.5 w-3.5" aria-hidden="true" />
                  {{ row.is_active ? 'Active' : 'Inactive' }}
                </button>
              </template>
            </ConfirmPopover>
          </template>
          <template #component_id="{ row }">
            <div class="flex items-center justify-end gap-1">
              <button type="button" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700" :aria-label="`View ${row.component_name}`" @click="viewing = row">
                <Eye class="h-4 w-4" />
              </button>
              <button type="button" class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700" :aria-label="`Edit ${row.component_name}`" @click="openEdit(row)">
                <Pencil class="h-4 w-4" />
              </button>
              <button type="button" class="rounded-md p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600" :aria-label="`Delete ${row.component_name}`" @click="deletion.ask(row)">
                <Trash2 class="h-4 w-4" />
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

    <!-- Create / edit -->
    <BaseModal v-if="formTarget" :title="formTarget.id === null ? 'New salary component' : 'Edit salary component'" max-width="max-w-md" @close="formTarget = null">
      <form class="grid gap-3" novalidate @submit.prevent="handleSave">
        <BaseInput id="sc_name" v-model="form.component_name" label="Component name" required :error="fieldErrors.component_name" />
        <BaseInput id="sc_percentage" v-model="form.percentage" label="Percentage (%)" inputmode="decimal" required placeholder="0–100" :error="fieldErrors.percentage" />
        <BaseCheckbox id="sc_active" v-model="form.is_active" label="Is active" />
        <p class="text-xs text-slate-500">Names are saved in capitals. The percentage is shown with the component; nothing is calculated from it yet.</p>
        <p v-if="formError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ formError }}</p>
        <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
          <BaseButton variant="secondary" type="button" :disabled="isSaving" @click="formTarget = null">Close</BaseButton>
          <BaseButton type="submit" :disabled="isSaving">{{ isSaving ? 'Saving…' : 'Save' }}</BaseButton>
        </div>
      </form>
    </BaseModal>

    <!-- View -->
    <BaseModal v-if="viewing" :title="viewing.component_name" max-width="max-w-md" @close="viewing = null">
      <dl class="grid grid-cols-[9rem_1fr] gap-x-4 gap-y-3 text-sm">
        <dt class="text-slate-500">Percentage</dt>
        <dd class="font-figure text-slate-900 tabular-nums">{{ formatPercentage(viewing.percentage) }}%</dd>
        <dt class="text-slate-500">Status</dt>
        <dd>
          <span class="rounded px-1.5 py-0.5 text-xs font-medium" :class="viewing.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'">
            {{ viewing.is_active ? 'Active' : 'Inactive' }}
          </span>
        </dd>
        <dt class="text-slate-500">Added</dt>
        <dd class="text-slate-900">{{ formatDateTime(viewing.created_at) }}</dd>
        <dt class="text-slate-500">Last changed</dt>
        <dd class="text-slate-900">{{ formatDateTime(viewing.updated_at) }}</dd>
      </dl>
      <div class="flex justify-end gap-3 border-t border-slate-200 pt-4">
        <BaseButton variant="secondary" @click="viewing = null">Close</BaseButton>
        <BaseButton :icon="Pencil" @click="openEdit(viewing)">Edit</BaseButton>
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

    <SpecialPasswordDialog
      v-if="deletion.target"
      title="Delete salary component"
      :message="`Delete ${deletion.target.component_name}? A component a salary period uses can't be deleted; switch it off instead.`"
      confirm-label="Delete"
      destructive
      :submitting="deletion.submitting"
      :error="deletion.error"
      @confirm="deletion.confirm"
      @cancel="deletion.cancel"
    />
  </div>
</template>
