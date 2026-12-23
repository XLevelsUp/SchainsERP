<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { queryId } from '@/lib/routeQuery'
import { Download, RefreshCw } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BalanceSheet from '@/components/company/BalanceSheet.vue'
import CompanyLocked from '@/components/company/CompanyLocked.vue'
import SpecialPasswordDialog from '@/admin/components/SpecialPasswordDialog.vue'
import { specialPasswordMessage, useCompanyLoad } from '@/lib/companyPassword'
import { rolesApi } from '@/lib/rolesApi'
import {
  balanceSheetTableColumns,
  downloadCsv,
  rolesHistoryApi,
  rolesHistoryCsv,
  rolesHistoryTitle,
} from '@/lib/rolesHistory'
import { useTableColumns } from '@/lib/useTableColumns'
import type { RolesHistorySource } from '@/lib/reportSources'
import type { Role, RolesHistoryResult } from '@/types'

/*
|--------------------------------------------------------------------------
| Roles History — GET /stock/reports/roles-history (app, heads only),
| /admin/reports/roles-history (console), 2026-12-01
|--------------------------------------------------------------------------
| Every active user's gold balance, optionally for one role, as the legacy
| screen lays it out; in the app only the signed-in head's mapped users
| (Head Employee Mappings, 2026-12-23), in the console every active user
| (components/company/BalanceSheet.vue):
|  - OUT (left): balance 0 or more, they hold our gold. Grams high → low.
|  - IN (right): a negative balance, we owe them. Grams low → high.
|  - TOTAL = OUT + IN, above and below the tables.
| The side follows the purity sign (the backend decides). A column the
| user's category doesn't track is blank. Per(%) only once a role is picked.
| Pink rows are outside vendors. The console passes its own `source`.
| Every load needs the special password (2026-12-02): opening the page, a
| Role change, Refresh and Export (useCompanyLoad).
|--------------------------------------------------------------------------
*/

const props = defineProps<{ source?: RolesHistorySource }>()

const source = computed<RolesHistorySource>(
  () => props.source ?? { fetch: rolesHistoryApi.get, loadRoles: () => rolesApi.list() },
)

const roles = ref<Role[]>([])
const roleOptions = computed(() =>
  roles.value
    .filter((r) => r.role.toUpperCase() !== 'ADMIN')
    .map((r) => ({ value: r.id, label: r.role }))
    .sort((a, b) => a.label.localeCompare(b.label)),
)
// Closing Stock's Role Wise Gold ⓘ opens this page on a role (?role_id=, 2026-12-02).
const route = useRoute()
const roleId = ref<number | null>(queryId(route.query.role_id))

async function loadRoles() {
  try {
    roles.value = await source.value.loadRoles()
  } catch {
    // Non-fatal: the Role filter just offers no options.
  }
}
async function reloadRoles() {
  roles.value = await source.value.loadRoles()
}

// The role the shown figures are for: a cancelled prompt puts the filter back.
let loadedRoleId: number | null = roleId.value
let revertingRole = false

const { result, isLoading, loadError, prompt, promptError, requestLoad, confirm, cancel } =
  useCompanyLoad<RolesHistoryResult>({
    fetch: (specialPassword) => source.value.fetch(roleId.value, specialPassword),
    onLoaded: (data, exportAfter) => {
      loadedRoleId = roleId.value
      if (exportAfter) exportCsv(data)
    },
    onCancel: () => {
      if (result.value && roleId.value !== loadedRoleId) {
        revertingRole = true
        roleId.value = loadedRoleId
      }
    },
  })

watch(roleId, () => {
  if (revertingRole) {
    revertingRole = false
    return
  }
  requestLoad()
})

// Per(%) only makes sense within one role (the legacy screen shows it then).
const withPercent = computed(() => !!result.value?.role)
const title = computed(() => rolesHistoryTitle(result.value?.role?.role))

// The user's columns (2026-12-08). Per(%) is offered once a role is shown.
const table = useTableColumns('company-roles-history', () =>
  balanceSheetTableColumns({ withRole: true, withPercent: withPercent.value, withVendor: true }),
)

function exportCsv(data: RolesHistoryResult) {
  downloadCsv(rolesHistoryCsv(data, !!data.role, table.customKeys), `roles-history-${(data.role?.role ?? 'all').toLowerCase()}.csv`)
}

onMounted(() => {
  loadRoles()
  requestLoad()
})

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader
      title="Roles History"
      :description="
        props.source
          ? 'Every active user\'s gold balance, for all roles or the one you pick.'
          : 'Your mapped users\' gold balance: who holds our gold (OUT) and whom we owe (IN). Active users only.'
      "
    >
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="requestLoad()">Refresh</BaseButton>
        <BaseButton :icon="Download" :disabled="!result || isLoading" @click="requestLoad(true)">Export</BaseButton>
      </template>
    </PageHeader>

    <BaseCard class="mb-3">
      <div class="grid gap-x-3 gap-y-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
        <BaseSelect
          id="rh_role"
          v-model="roleId"
          label="Role"
          size="sm"
          placeholder="All roles…"
          :options="roleOptions"
          :reload="reloadRoles"
        />
      </div>
    </BaseCard>

    <p v-if="loadError" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
      {{ loadError }}
    </p>

    <CompanyLocked
      v-if="!result"
      page-title="Roles History"
      :loading="isLoading"
      :prompting="!!prompt"
      @ask="requestLoad()"
    />
    <BalanceSheet
      v-else
      :sheet="result"
      :title="title"
      :columns="{ withRole: true, withPercent, withVendor: true }"
      :table="table"
      test-prefix="rh"
      :refreshing="isLoading"
    />

    <SpecialPasswordDialog
      v-if="prompt"
      title="Roles History"
      :message="specialPasswordMessage('Roles History', !!props.source)"
      :confirm-label="prompt.exportAfter ? 'Load & export' : 'Load'"
      :submitting="isLoading"
      :error="promptError"
      @confirm="confirm"
      @cancel="cancel"
    />
  </div>
</template>
