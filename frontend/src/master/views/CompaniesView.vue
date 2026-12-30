<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Check, KeyRound, Pencil, Plus, RefreshCw, X } from 'lucide-vue-next'
import SpecialPasswordDialog from '@/admin/components/SpecialPasswordDialog.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCheckbox from '@/components/ui/BaseCheckbox.vue'
import BaseFileInput from '@/components/ui/BaseFileInput.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseTextarea from '@/components/ui/BaseTextarea.vue'
import DataTable from '@/components/ui/DataTable.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import { ApiError } from '@/lib/api'
import { LOGIN_PASSWORD_PROMPT, useConfirmedDelete } from '@/lib/confirmDelete'
import { formatDateTime } from '@/lib/date'
import { useCompactPage } from '@/lib/density'
import { useToastStore } from '@/stores/toast'
import type { Company, DataTableColumn } from '@/types'
import AdminFields from '../components/AdminFields.vue'
import {
  adminErrors,
  adminForm,
  companyErrors,
  companyForm,
  newCompanyForm,
  type AdminForm,
  type CompanyForm,
  type FormErrors,
  type NewCompanyForm,
} from '../lib/companyForm'
import { readErrors } from '../lib/errors'
import { companiesApi } from '../lib/masterApi'

/*
| Master console: Companies (agreed 2026-12-30). Each company has its own
| users, roles, items and entries, and its own admin; its people see only
| its data. This page adds companies and their admins, and shows nothing
| from inside one. No delete: switch a company off instead, which locks out
| its users and its admin until it's switched on again.
|
| No Columns button: a master account keeps no table setups.
*/

const columns: DataTableColumn<Company>[] = [
  { key: 'name', label: 'Company' },
  { key: 'code', label: 'Code' },
  { key: 'phone_no', label: 'Phone' },
  { key: 'admin', label: 'Admin' },
  { key: 'created_at', label: 'Added' },
  { key: 'is_active', label: 'Status' },
  { key: 'id', label: '' },
]

const toast = useToastStore()
const companies = ref<Company[]>([])
const isLoading = ref(false)
const loadError = ref('')
const statusFilter = ref<'active' | 'inactive' | 'all'>('active')
const statusOptions = [
  { value: 'active', label: 'Active' },
  { value: 'inactive', label: 'Inactive' },
  { value: 'all', label: 'All' },
]
const rows = computed(() =>
  companies.value.filter((c) => statusFilter.value === 'all' || c.is_active === (statusFilter.value === 'active')),
)

async function load() {
  if (isLoading.value) return
  isLoading.value = true
  loadError.value = ''
  try {
    companies.value = await companiesApi.list()
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load companies.'
  } finally {
    isLoading.value = false
  }
}
onMounted(load)

// ---- forms ----------------------------------------------------------------
type Dialog =
  | { kind: 'new'; form: NewCompanyForm }
  | { kind: 'edit'; company: Company; form: CompanyForm }
  | { kind: 'admin'; company: Company; form: AdminForm }

const dialog = ref<Dialog | null>(null)
const errors = ref<FormErrors>({})
const formMessage = ref('')
const isSaving = ref(false)
const copyOptions = computed(() => companies.value.map((c) => ({ value: c.id, label: c.name })))

const dialogTitle = computed(() => {
  if (!dialog.value) return ''
  if (dialog.value.kind === 'new') return 'New company'
  return dialog.value.kind === 'edit' ? `Edit ${dialog.value.company.name}` : `Admin of ${dialog.value.company.name}`
})

function open(next: Dialog) {
  errors.value = {}
  formMessage.value = ''
  dialog.value = next
}

function close() {
  if (!isSaving.value) dialog.value = null
}

const logoFiles = computed({
  get: () => (dialog.value && dialog.value.kind !== 'admin' && dialog.value.form.logo ? [dialog.value.form.logo] : []),
  set: (files: File[]) => {
    if (dialog.value && dialog.value.kind !== 'admin') dialog.value.form.logo = files[0] ?? null
  },
})

function check(d: Dialog): FormErrors {
  if (d.kind === 'edit') return companyErrors(d.form)
  if (d.kind === 'new') {
    return {
      ...companyErrors(d.form),
      ...adminErrors(d.form, false),
      ...(d.form.copy_from === null ? { copy_from: 'Choose a company.' } : {}),
    }
  }
  return {
    ...adminErrors(d.form, d.company.admin !== null),
    ...(d.form.current_password ? {} : { current_password: 'Enter your login password.' }),
  }
}

async function save() {
  const d = dialog.value
  if (!d || isSaving.value) return
  formMessage.value = ''
  errors.value = check(d)
  if (Object.keys(errors.value).length) return

  isSaving.value = true
  try {
    if (d.kind === 'new') await companiesApi.create(d.form)
    else if (d.kind === 'edit') await companiesApi.update(d.company.id, d.form)
    else await companiesApi.saveAdmin(d.company.id, d.form)
    dialog.value = null
    toast.show(d.kind === 'new' ? `${d.form.name.trim()} created.` : 'Saved.', 'success')
    load()
  } catch (err) {
    const read = readErrors(err, 'Could not save.')
    errors.value = read.errors
    formMessage.value = read.message
  } finally {
    isSaving.value = false
  }
}

// ---- status ---------------------------------------------------------------
const status = useConfirmedDelete<Company>({
  run: async (company, password) => {
    const saved = await companiesApi.setStatus(company.id, !company.is_active, password)
    toast.show(`${saved.name} is ${saved.is_active ? 'active' : 'inactive'}.`, 'success')
    load()
  },
  onError: (err) => toast.show(err instanceof ApiError ? err.message : 'Could not change the status.', 'error'),
})

useCompactPage()
</script>

<template>
  <div>
    <PageHeader
      title="Companies"
      description="Each company has its own users, roles, items and entries, and its own admin."
    >
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="load">Refresh</BaseButton>
        <BaseButton :icon="Plus" :disabled="!companies.length" @click="open({ kind: 'new', form: newCompanyForm(companies) })">
          New company
        </BaseButton>
      </template>
    </PageHeader>

    <BaseSelect v-model="statusFilter" aria-label="Filter by status" size="sm" class="mb-3 w-40" :options="statusOptions" />

    <div
      v-if="loadError"
      class="mb-3 flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      <span>{{ loadError }}</span>
      <button type="button" class="font-medium underline" @click="load">Try again</button>
    </div>

    <LoadingOverlay :loading="isLoading">
      <DataTable :columns="columns" :rows="rows" :empty-message="isLoading ? 'Loading companies…' : 'No companies match this filter.'">
        <template #name="{ row }">
          <div class="flex items-center gap-2">
            <img v-if="row.logo_url" :src="row.logo_url" alt="" class="h-6 w-6 rounded object-contain" />
            <span class="font-medium text-slate-900">{{ row.name }}</span>
          </div>
        </template>
        <template #phone_no="{ row }">{{ row.phone_no ?? '—' }}</template>
        <template #admin="{ row }">
          <template v-if="row.admin">
            {{ row.admin.name }} <span class="text-slate-500">({{ row.admin.user_name }})</span>
            <span v-if="!row.admin.is_active" class="ml-1 rounded bg-red-50 px-1.5 py-0.5 text-xs font-medium text-red-600">Inactive</span>
          </template>
          <span v-else class="text-amber-700">No admin yet</span>
        </template>
        <template #created_at="{ row }">{{ row.created_at ? formatDateTime(row.created_at) : '—' }}</template>
        <template #is_active="{ row }">
          <button
            type="button"
            class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-xs font-medium"
            :class="row.is_active ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' : 'bg-red-50 text-red-600 hover:bg-red-100'"
            :aria-label="`${row.is_active ? 'Deactivate' : 'Activate'} ${row.name}`"
            @click="status.ask(row)"
          >
            <component :is="row.is_active ? Check : X" class="h-3.5 w-3.5" aria-hidden="true" />
            {{ row.is_active ? 'Active' : 'Inactive' }}
          </button>
        </template>
        <template #id="{ row }">
          <div class="flex justify-end gap-1">
            <button
              type="button"
              class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
              :aria-label="`Edit ${row.name}`"
              title="Edit company"
              @click="open({ kind: 'edit', company: row, form: companyForm(row) })"
            >
              <Pencil class="h-4 w-4" />
            </button>
            <button
              type="button"
              class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
              :aria-label="`Admin of ${row.name}`"
              title="Change its admin"
              @click="open({ kind: 'admin', company: row, form: adminForm(row) })"
            >
              <KeyRound class="h-4 w-4" />
            </button>
          </div>
        </template>
      </DataTable>
    </LoadingOverlay>

    <BaseModal v-if="dialog" :title="dialogTitle" max-width="max-w-2xl" @close="close">
      <form class="flex flex-col gap-5" novalidate @submit.prevent="save">
        <template v-if="dialog.kind !== 'admin'">
          <div class="grid gap-3 sm:grid-cols-2">
            <BaseInput id="company_name" v-model="dialog.form.name" label="Company name" required :error="errors.name" />
            <BaseInput id="company_code" v-model="dialog.form.code" label="Code" placeholder="SAKTHI" required :error="errors.code" />
            <BaseInput id="company_phone" v-model="dialog.form.phone_no" label="Phone" inputmode="numeric" maxlength="10" :error="errors.phone_no" />
            <BaseSelect
              v-if="dialog.kind === 'new'"
              v-model="dialog.form.copy_from"
              label="Copy setup lists from"
              :options="copyOptions"
              no-clear
              :error="errors.copy_from"
            />
          </div>
          <BaseTextarea id="company_address" v-model="dialog.form.address" label="Address" :rows="2" :error="errors.address" />
          <div>
            <BaseFileInput id="company_logo" v-model="logoFiles" label="Logo" :multiple="false" compact />
            <p v-if="errors.logo" class="mt-1 text-sm text-red-600">{{ errors.logo }}</p>
            <BaseCheckbox
              v-if="dialog.kind === 'edit' && dialog.company.logo_url && !dialog.form.logo"
              v-model="dialog.form.remove_logo"
              class="mt-2"
              label="Remove the current logo"
            />
          </div>
        </template>

        <section v-if="dialog.kind === 'new'" class="border-t border-slate-200 pt-4">
          <h3 class="text-sm font-semibold text-slate-900">Its admin</h3>
          <p class="mt-0.5 mb-3 text-xs text-slate-500">
            Signs in at /admin/login and creates the company's users. The company starts with a copy of the roles,
            items, cash categories, wastage types, descriptions and salary components, and no users or balances.
          </p>
          <AdminFields v-model="dialog.form" :errors="errors" />
        </section>

        <template v-if="dialog.kind === 'admin'">
          <p v-if="dialog.company.admin" class="text-xs text-slate-500">
            Leave a password empty to keep the current one. A new login password signs the admin out everywhere.
          </p>
          <AdminFields v-model="dialog.form" :errors="errors" :keep-empty="dialog.company.admin !== null" />
          <BaseCheckbox v-if="dialog.company.admin" v-model="dialog.form.admin_is_active" label="Active" />
          <BaseInput
            id="current_password"
            v-model="dialog.form.current_password"
            label="Your login password"
            secret
            required
            :error="errors.current_password"
          />
        </template>

        <p v-if="formMessage" class="text-sm text-red-600">{{ formMessage }}</p>
        <div class="flex justify-end gap-3 border-t border-slate-200 pt-4">
          <BaseButton variant="secondary" type="button" :disabled="isSaving" @click="close">Cancel</BaseButton>
          <BaseButton type="submit" :disabled="isSaving">{{ isSaving ? 'Saving…' : 'Save' }}</BaseButton>
        </div>
      </form>
    </BaseModal>

    <SpecialPasswordDialog
      v-if="status.target"
      v-bind="LOGIN_PASSWORD_PROMPT"
      :title="status.target.is_active ? 'Switch company off' : 'Switch company on'"
      :message="
        status.target.is_active
          ? `${status.target.name}'s users and admin are signed out and can't sign in until it's switched on again. Nothing is deleted.`
          : `${status.target.name}'s users and admin can sign in again.`
      "
      :confirm-label="status.target.is_active ? 'Switch off' : 'Switch on'"
      :destructive="status.target.is_active"
      :submitting="status.submitting"
      :error="status.error"
      @confirm="status.confirm"
      @cancel="status.cancel"
    />
  </div>
</template>
