<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { computed, onMounted, reactive, ref } from 'vue'
import { Check, Eye, Plus, RefreshCw, Search, X } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseCheckbox from '@/components/ui/BaseCheckbox.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import DataTable from '@/components/ui/DataTable.vue'
import { useTableColumns } from '@/lib/useTableColumns'
import { ApiError } from '@/lib/api'
import { formatDateTime } from '@/lib/date'
import { createRolesApi, isRoleActive } from '@/lib/rolesApi'
import {
  CASH_ACTION_GROUPS,
  CASH_ACTION_LABELS,
  cashActionsSummary,
  roleCashActions,
  sameCashActions,
  sortCashActions,
} from '@/lib/cashActions'
import { useToastStore } from '@/stores/toast'
import type { CashActionKey, DataTableColumn, Role } from '@/types'
import SpecialPasswordDialog from '../components/SpecialPasswordDialog.vue'
import { adminApiWithSpecialPassword } from '../lib/adminApi'
import { rolesApi } from '../lib/resources'

/*
|--------------------------------------------------------------------------
| Admin console — Roles (agreed 2026-11-20)
|--------------------------------------------------------------------------
| The roles users can be given. Admins create and view them: a name and an
| active status. No edit or delete.
|
| The status can be switched (agreed 2026-11-23): click it, then confirm
| with the special password; the password prompt is the confirm. While a
| role is inactive it drops out of the Role pickers, and its users can't
| sign in to the app: sign-in refuses them and an open session ends on its
| next request (backend: RoleStatusController, EnsureAppSession). Their
| own account status is untouched, so switching the role back on lets them
| in again.
|
| Names are saved in capitals and must be unique (RoleController), like
| the existing HEAD / EMPLOYEE / CUSTOMER.
|
| The list is small and comes back whole, so search and the status filter
| run here. The status filter starts on Active, as the old screen did.
|--------------------------------------------------------------------------
*/

type StatusFilter = 'all' | 'active' | 'inactive'

const statusOptions: { value: StatusFilter; label: string }[] = [
  { value: 'active', label: 'Active' },
  { value: 'inactive', label: 'Inactive' },
  { value: 'all', label: 'All' },
]

// Table row: the role plus its position in the filtered list (the # column).
interface RoleRow extends Role {
  position: number
}

const columns: DataTableColumn<RoleRow>[] = [
  { key: 'position', label: '#', pinned: 'start' },
  { key: 'role', label: 'Role', locked: true },
  { key: 'is_active', label: 'Status' },
  { key: 'id', label: '', pinned: 'end' },
]
const tableColumns = useTableColumns('roles', columns)

const toast = useToastStore()

const roles = ref<Role[]>([])
const isLoading = ref(false)
const loadError = ref('')
const search = ref('')
const statusFilter = ref<StatusFilter>('active')

async function loadRoles() {
  if (isLoading.value) return
  isLoading.value = true
  loadError.value = ''
  try {
    // The API lists newest first; the screen reads oldest first, like the
    // old one (HEAD, EMPLOYEE, CUSTOMER, ...).
    roles.value = [...(await rolesApi.list())].sort((a, b) => a.id - b.id)
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load roles.'
  } finally {
    isLoading.value = false
  }
}

onMounted(loadRoles)

const rows = computed<RoleRow[]>(() => {
  const query = search.value.trim().toLowerCase()
  return roles.value
    .filter((role) => !query || role.role.toLowerCase().includes(query))
    .filter((role) => {
      if (statusFilter.value === 'all') return true
      return isRoleActive(role) === (statusFilter.value === 'active')
    })
    .map((role, index) => ({ ...role, position: index + 1 }))
})

const summary = computed(() => {
  if (!roles.value.length) return ''
  return `Showing ${rows.value.length} of ${roles.value.length} roles`
})

const isFiltered = computed(() => search.value.trim() !== '' || statusFilter.value !== 'all')

// ---- create ---------------------------------------------------------------
const isFormOpen = ref(false)
const form = reactive({ role: '', is_active: true })
const formError = ref('')
const isSaving = ref(false)

function openCreateForm() {
  Object.assign(form, { role: '', is_active: true })
  formError.value = ''
  isFormOpen.value = true
}

function closeForm() {
  isFormOpen.value = false
}

async function handleCreate() {
  if (isSaving.value) return
  formError.value = ''
  if (!form.role.trim()) {
    formError.value = 'Role name is required.'
    return
  }

  isSaving.value = true
  try {
    const saved = await rolesApi.create({ role: form.role.trim(), touch: null, is_active: form.is_active })
    isFormOpen.value = false
    toast.show(`Role ${saved.role} created.`, 'success')
    // Show the new role even when the status filter would hide it.
    if (statusFilter.value !== 'all' && isRoleActive(saved) !== (statusFilter.value === 'active')) {
      statusFilter.value = 'all'
    }
    search.value = ''
    await loadRoles()
  } catch (err) {
    formError.value =
      err instanceof ApiError
        ? (err.errors?.role?.[0] ?? err.errors?.is_active?.[0] ?? err.message)
        : 'Failed to create the role.'
  } finally {
    isSaving.value = false
  }
}

// ---- status (special password) ----------------------------------------------
const statusTarget = ref<Role | null>(null)
const statusError = ref('')
const isChangingStatus = ref(false)

function askStatusChange(role: Role) {
  statusTarget.value = role
  statusError.value = ''
}

const statusMessage = computed(() => {
  const role = statusTarget.value
  if (!role) return ''
  return isRoleActive(role)
    ? `Deactivate ${role.role}? Users with this role can't sign in to the app until it's activated again, and anyone signed in is signed out. It also can't be picked for new users. Enter your special password to confirm.`
    : `Activate ${role.role}? Users with this role can sign in again, and it can be picked for new users. Enter your special password to confirm.`
})

async function handleStatusChange(specialPassword: string) {
  const role = statusTarget.value
  if (!role || isChangingStatus.value) return
  isChangingStatus.value = true
  statusError.value = ''
  try {
    const result = await createRolesApi(adminApiWithSpecialPassword(specialPassword)).setStatus(
      role.id,
      !isRoleActive(role),
    )
    statusTarget.value = null
    const users = result.users_count === 1 ? '1 user' : `${result.users_count} users`
    toast.show(
      result.is_active
        ? `Role ${result.role} activated.`
        : `Role ${result.role} deactivated. ${users} on it can't sign in until it's activated again.`,
      'success',
    )
    await loadRoles()
  } catch (err) {
    if (err instanceof ApiError && (err.errors?.special_password || err.status === 429)) {
      // Wrong special password, or locked out: keep the dialog open.
      statusError.value = err.errors?.special_password?.[0] ?? err.message
    } else {
      statusTarget.value = null
      toast.show(err instanceof ApiError ? err.message : 'Failed to change the status.', 'error')
    }
  } finally {
    isChangingStatus.value = false
  }
}

// ---- view -----------------------------------------------------------------
const viewing = ref<Role | null>(null)

// The role's Cash Management buttons (2026-12-19): ticked here, saved with
// Save, no special password (audited). A role never set shows its starting
// values (SALARY: PAY and RECEIVE; every other role: all seven).
const cashDraft = ref<CashActionKey[]>([])
const cashError = ref('')
const isSavingCash = ref(false)

function openView(role: Role) {
  viewing.value = role
  cashDraft.value = roleCashActions(role)
  cashError.value = ''
}

function closeView() {
  if (isSavingCash.value) return
  viewing.value = null
}

const cashChanged = computed(
  () => viewing.value !== null && !sameCashActions(cashDraft.value, roleCashActions(viewing.value)),
)

function toggleCashAction(action: CashActionKey, on: boolean) {
  const others = cashDraft.value.filter((a) => a !== action)
  cashDraft.value = sortCashActions(on ? [...others, action] : others)
}

async function saveCashActions() {
  const role = viewing.value
  if (!role || isSavingCash.value || !cashChanged.value) return
  isSavingCash.value = true
  cashError.value = ''
  try {
    const saved = await rolesApi.setCashActions(role.id, sortCashActions(cashDraft.value))
    roles.value = roles.value.map((r) => (r.id === saved.id ? { ...r, ...saved } : r))
    viewing.value = { ...role, ...saved }
    cashDraft.value = roleCashActions(saved)
    toast.show(`Cash Management buttons for ${saved.role} saved: ${cashActionsSummary(cashDraft.value)}.`, 'success')
  } catch (err) {
    cashError.value =
      err instanceof ApiError
        ? (Object.values(err.errors ?? {})[0]?.[0] ?? err.message)
        : 'Failed to save the Cash Management buttons.'
  } finally {
    isSavingCash.value = false
  }
}

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader
      title="Roles"
      description="The roles users can be given. Click a status to switch it. While a role is inactive, its users can't sign in and it can't be picked for new users."
    >
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="loadRoles">
          Refresh
        </BaseButton>
        <BaseButton :icon="Plus" @click="openCreateForm">New role</BaseButton>
      </template>
    </PageHeader>

    <BaseCard v-if="isFormOpen" class="mb-3">
      <div class="mb-3 flex items-center justify-between">
        <h2 class="text-sm font-semibold text-slate-900">New role</h2>
        <button
          type="button"
          class="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
          aria-label="Close form"
          @click="closeForm"
        >
          <X class="h-4 w-4" />
        </button>
      </div>

      <form class="flex flex-col gap-3" @submit.prevent="handleCreate">
        <div class="max-w-sm">
          <BaseInput
            id="role_name"
            v-model="form.role"
            label="Role name"
            placeholder="JOB WORK"
            required
            :error="formError"
          />
          <p class="mt-1 text-xs text-slate-500">Saved in capitals. Must not match an existing role.</p>
        </div>
        <BaseCheckbox v-model="form.is_active" label="Active" />

        <div class="flex items-center gap-3 border-t border-slate-200 pt-4">
          <BaseButton type="submit" :disabled="isSaving">
            {{ isSaving ? 'Creating…' : 'Create role' }}
          </BaseButton>
          <BaseButton variant="secondary" type="button" :disabled="isSaving" @click="closeForm">
            Cancel
          </BaseButton>
        </div>
      </form>
    </BaseCard>

    <div class="mb-3 flex flex-wrap items-end gap-3">
      <BaseInput
        v-model="search"
        type="search"
        :icon="Search"
        placeholder="Search roles…"
        aria-label="Search roles"
        class="w-full max-w-xs"
      />
      <BaseSelect
        v-model="statusFilter"
        aria-label="Filter by status"
        size="sm"
        class="w-40"
        :options="statusOptions"
      />
      <span v-if="summary" class="ml-auto text-sm text-slate-500 tabular-nums">{{ summary }}</span>
    </div>

    <div
      v-if="loadError"
      class="mb-3 flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      <span>{{ loadError }}</span>
      <button type="button" class="font-medium underline" @click="loadRoles">Try again</button>
    </div>

    <div
      v-if="isLoading && !roles.length"
      class="rounded-lg border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
    >
      Loading roles…
    </div>

    <LoadingOverlay v-else :loading="isLoading">
    <div class="mb-2 flex justify-end">
      <ColumnPicker :table="tableColumns" />
    </div>
    <DataTable
      :columns="tableColumns.columns"
      :rows="rows"
      :empty-message="isFiltered ? 'No roles match these filters.' : 'No roles yet. Create the first one.'"
    >
      <template #position="{ value }">
        <span class="text-slate-500 tabular-nums">{{ value }}</span>
      </template>

      <template #role="{ value }">
        <span class="font-medium text-slate-900">{{ value }}</span>
      </template>

      <template #is_active="{ row }">
        <button
          type="button"
          class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-xs font-medium disabled:opacity-50"
          :class="
            isRoleActive(row)
              ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
              : 'bg-red-50 text-red-600 hover:bg-red-100'
          "
          :disabled="isChangingStatus && statusTarget?.id === row.id"
          :title="isRoleActive(row) ? 'Click to deactivate' : 'Click to activate'"
          :aria-label="`${isRoleActive(row) ? 'Deactivate' : 'Activate'} ${row.role}`"
          @click="askStatusChange(row)"
        >
          <Check v-if="isRoleActive(row)" class="h-3.5 w-3.5" aria-hidden="true" />
          <X v-else class="h-3.5 w-3.5" aria-hidden="true" />
          {{ isRoleActive(row) ? 'Active' : 'Inactive' }}
        </button>
      </template>

      <template #id="{ row }">
        <div class="flex justify-end">
          <button
            type="button"
            class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700"
            :aria-label="`View ${row.role}`"
            @click="openView(row)"
          >
            <Eye class="h-4 w-4" />
          </button>
        </div>
      </template>
    </DataTable>
    </LoadingOverlay>

    <BaseModal v-if="viewing" :title="viewing.role" max-width="max-w-md" @close="closeView">
      <dl class="grid grid-cols-[8rem_1fr] gap-x-4 gap-y-3 text-sm">
        <dt class="text-slate-500">Role</dt>
        <dd class="font-medium text-slate-900">{{ viewing.role }}</dd>
        <dt class="text-slate-500">Status</dt>
        <dd>
          <span
            class="inline-flex rounded px-1.5 py-0.5 text-xs font-medium"
            :class="isRoleActive(viewing) ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'"
          >
            {{ isRoleActive(viewing) ? 'Active' : 'Inactive' }}
          </span>
        </dd>
        <dt class="text-slate-500">Added</dt>
        <dd class="text-slate-900">{{ formatDateTime(viewing.added_at) }}</dd>
        <dt class="text-slate-500">ID</dt>
        <dd class="text-slate-900 tabular-nums">{{ viewing.id }}</dd>
      </dl>

      <section
        class="border-t border-slate-200 pt-4"
        aria-labelledby="role-cash-actions-heading"
        data-testid="role-cash-actions"
      >
        <h3 id="role-cash-actions-heading" class="text-sm font-semibold text-slate-900">
          Cash Management buttons
        </h3>
        <p class="mt-0.5 text-xs text-slate-500">
          The buttons shown for a {{ viewing.role }} user in Cash Management. Unticked ones are hidden there and
          refused from every screen.
          <template v-if="viewing.cash_actions == null">Never changed: these are the starting values.</template>
        </p>
        <div class="mt-3 grid grid-cols-2 gap-4">
          <fieldset v-for="group in CASH_ACTION_GROUPS" :key="group.key">
            <legend class="mb-1.5 text-xs font-medium text-slate-500">{{ group.label }}</legend>
            <div class="space-y-1.5">
              <BaseCheckbox
                v-for="action in group.actions"
                :id="`cash_action_${action}`"
                :key="action"
                :model-value="cashDraft.includes(action)"
                :label="CASH_ACTION_LABELS[action]"
                :disabled="isSavingCash"
                @update:model-value="(on: boolean) => toggleCashAction(action, on)"
              />
            </div>
          </fieldset>
        </div>
        <p v-if="cashError" class="mt-2 text-sm text-red-600" role="alert">{{ cashError }}</p>
      </section>

      <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
        <BaseButton variant="secondary" :disabled="isSavingCash" @click="closeView">Close</BaseButton>
        <BaseButton :disabled="!cashChanged" :loading="isSavingCash" @click="saveCashActions">Save</BaseButton>
      </div>
    </BaseModal>

    <SpecialPasswordDialog
      v-if="statusTarget"
      :title="isRoleActive(statusTarget) ? 'Deactivate role' : 'Activate role'"
      :message="statusMessage"
      :confirm-label="isRoleActive(statusTarget) ? 'Deactivate' : 'Activate'"
      :destructive="isRoleActive(statusTarget)"
      :submitting="isChangingStatus"
      :error="statusError"
      @confirm="handleStatusChange"
      @cancel="statusTarget = null"
    />
  </div>
</template>
