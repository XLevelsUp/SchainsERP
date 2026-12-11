<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import { useTableColumns } from '@/lib/useTableColumns'
import { totalRow } from '@/lib/columnPrefs'
import { COMPLETE_HISTORY_COLUMNS, COMPLETE_HISTORY_TOTALS } from '@/lib/completeHistory'
import type { CompleteHistoryRow } from '@/types'
import { computed, onMounted, reactive, ref } from 'vue'
import { Download, RefreshCw } from 'lucide-vue-next'
import { useRoute } from 'vue-router'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import CompanyLocked from '@/components/company/CompanyLocked.vue'
import SpecialPasswordDialog from '@/admin/components/SpecialPasswordDialog.vue'
import { specialPasswordMessage, useCompanyLoad } from '@/lib/companyPassword'
import {
  completeHistoryApi,
  completeHistoryCsv,
  completeHistoryQuery,
  defaultCompleteHistoryFilters,
  type CompleteHistoryFilterValues,
} from '@/lib/completeHistory'
import { formatDateTime } from '@/lib/date'
import { queryDate } from '@/lib/routeQuery'
import { downloadCsv, formatBalance } from '@/lib/rolesHistory'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { userOptionLabel } from '@/lib/userLabel'
import type { CompleteHistorySource } from '@/lib/reportSources'
import type { CompleteHistoryResult, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| Completed History Report — GET /stock/reports/complete-history (app,
| heads only), /admin/reports/complete-history (console), 2026-12-02
|--------------------------------------------------------------------------
| A company group page: every completed stretch of a user's stock ledger
| (complete_history), newest first. Filters as on the legacy screen: User,
| From Date (empty = from the start), To Date (today). TOTAL (Grams, Purity,
| Amount) above and below the table. Stock IDs open ID Wise.
|
| Every load needs the special password: opening the page, Search, Refresh
| and Export. The figures shown are the ones the last load returned; a
| cancelled prompt keeps them. The console passes its own `source`.
|
| Nothing writes complete_history yet (the Complete action isn't built), so
| the table is empty until it is.
|--------------------------------------------------------------------------
*/

const props = defineProps<{ source?: CompleteHistorySource }>()

const source = computed<CompleteHistorySource>(
  () =>
    props.source ?? {
      fetch: completeHistoryApi.get,
      loadUsers: () => userDetailsApi.list(undefined, 'stock'),
    },
)
const idWisePath = computed(() => (props.source ? '/admin/id-wise-report' : '/id-wise-report'))

// Closing Stock's ⓘ opens this page on one day (?date=, 2026-12-02).
const route = useRoute()
const linkedDate = queryDate(route.query.date)
const filters = reactive<CompleteHistoryFilterValues>({
  ...defaultCompleteHistoryFilters(),
  ...(linkedDate ? { from_date: linkedDate, to_date: linkedDate } : {}),
})

const users = ref<UserDetailListItem[]>([])
const userOptions = computed(() => users.value.map((u) => ({ value: u.id, label: userOptionLabel(u) })))

async function loadUsers() {
  try {
    users.value = await source.value.loadUsers()
  } catch {
    // Non-fatal: the User filter just offers no options.
  }
}
async function reloadUsers() {
  users.value = await source.value.loadUsers()
}

const { result, isLoading, loadError, prompt, promptError, requestLoad, confirm, cancel } =
  useCompanyLoad<CompleteHistoryResult>({
    fetch: (specialPassword) => source.value.fetch(completeHistoryQuery(filters), specialPassword),
    onLoaded: (data, exportAfter) => {
      if (exportAfter) downloadCsv(completeHistoryCsv(data, tableColumns.customKeys), `completed-history-${filters.to_date || 'all'}.csv`)
    },
  })

// The user's columns (2026-12-08), on screen and in the export.
const tableColumns = useTableColumns('completed-history', COMPLETE_HISTORY_COLUMNS)
const totalCells = computed(() => totalRow(tableColumns.columns, Object.keys(COMPLETE_HISTORY_TOTALS)))
function totalOf(key: string): string {
  const figure = COMPLETE_HISTORY_TOTALS[key as keyof CompleteHistoryRow]
  return figure && result.value ? num(result.value.totals[figure]) : ''
}
function cellText(row: CompleteHistoryRow, key: keyof CompleteHistoryRow): string {
  switch (key) {
    case 'complete_id':
      return String(row.complete_id)
    case 'user_name':
    case 'added_by_name':
      return String(row[key] ?? '—')
    case 'added_at':
      return formatDateTime(row.added_at)
    case 'rate':
      return num(String(row.rate), 2)
    default:
      return num(String(row[key] ?? ''))
  }
}

function clearFilters() {
  Object.assign(filters, defaultCompleteHistoryFilters())
  requestLoad()
}

function num(value: string, places = 3): string {
  return formatBalance(value, places) || '0'
}

onMounted(() => {
  loadUsers()
  requestLoad()
})

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader
      title="Completed History Report"
      description="Completed stretches of each user's stock: closing grams and purity, rate, hallmark and amount."
    >
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="requestLoad()">Refresh</BaseButton>
        <BaseButton :icon="Download" :disabled="!result || isLoading" @click="requestLoad(true)">Export</BaseButton>
      </template>
    </PageHeader>

    <BaseCard class="mb-3">
      <div class="grid gap-x-3 gap-y-2 sm:grid-cols-3 xl:grid-cols-6">
        <BaseSelect
          id="chr_user"
          v-model="filters.user_id"
          label="User"
          size="sm"
          placeholder="All users…"
          :options="userOptions"
          :reload="reloadUsers"
        />
        <BaseInput id="chr_from_date" v-model="filters.from_date" label="From Date" type="date" size="sm" clearable />
        <BaseInput id="chr_to_date" v-model="filters.to_date" label="To Date" type="date" size="sm" clearable />
        <!-- Compact: the buttons take the last free cells of the filter grid. -->
        <div class="flex flex-wrap items-end justify-end gap-2 sm:col-span-full xl:col-[span_2/-1] xl:self-end">
          <BaseButton variant="secondary" type="button" :disabled="isLoading" @click="clearFilters">Clear</BaseButton>
          <BaseButton type="button" :disabled="isLoading" @click="requestLoad()">{{ isLoading ? 'Loading…' : 'Search' }}</BaseButton>
        </div>
      </div>
      <p class="mt-2 text-xs text-slate-500">Leave From Date empty to start from the first record.</p>
    </BaseCard>

    <p v-if="loadError" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
      {{ loadError }}
    </p>

    <CompanyLocked
      v-if="!result"
      page-title="Completed History Report"
      :loading="isLoading"
      :prompting="!!prompt"
      @ask="requestLoad()"
    />

    <LoadingOverlay v-else :loading="isLoading">
      <div
        class="mx-auto mb-3 max-w-sm rounded-lg border border-slate-300 bg-white px-3 py-2 text-center shadow-sm"
        data-testid="chr-summary-top"
      >
        <div class="text-xs font-semibold tracking-wide text-slate-700 uppercase">Total</div>
        <div class="mt-1 text-sm tabular-nums text-slate-700">
          Grams <span class="font-semibold text-slate-900">{{ num(result.totals.grams) }}</span>
          · Purity <span class="font-semibold text-gold-700">{{ num(result.totals.purity) }}</span>
          · Amount <span class="font-semibold text-slate-900">{{ num(result.totals.amount) }}</span>
        </div>
      </div>

      <section class="overflow-hidden rounded-lg border border-slate-200 bg-white" aria-labelledby="chr_title">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-slate-200 px-3 py-2">
          <h2 id="chr_title" class="text-sm font-semibold text-slate-900">Completed</h2>
          <span class="rounded bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums text-slate-600">
            {{ result.count }}
          </span>
          <span v-if="isLoading" class="text-xs text-slate-500">refreshing…</span>
          <ColumnPicker :table="tableColumns" class="ml-auto" />
        </div>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-[13px]" data-testid="chr-table">
            <thead class="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
              <tr>
                <th
                  v-for="column in tableColumns.columns"
                  :key="column.key"
                  scope="col"
                  class="px-2.5 py-2"
                  :class="column.align === 'right' ? 'text-right' : 'text-left'"
                >
                  {{ column.label }}
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="result.count === 0">
                <td :colspan="tableColumns.columns.length" class="px-2.5 py-8 text-center text-sm text-slate-500">
                  No completed records for these filters.
                </td>
              </tr>
              <tr v-for="row in result.records" :key="row.complete_id" class="hover:bg-slate-50">
                <template v-for="column in tableColumns.columns" :key="column.key">
                  <td
                    v-if="column.key === 'from_stock_id' || column.key === 'to_stock_id'"
                    class="px-2.5 py-1.5 text-right tabular-nums"
                  >
                    <RouterLink
                      v-if="row[column.key]"
                      :to="{ path: idWisePath, query: { stock_id: String(row[column.key]) } }"
                      class="text-slate-700 underline decoration-slate-300 underline-offset-2 hover:text-slate-900"
                      :title="`Open stock #${row[column.key]} in ID Wise`"
                    >{{ row[column.key] }}</RouterLink>
                    <span v-else>—</span>
                  </td>
                  <td
                    v-else
                    class="px-2.5 py-1.5"
                    :class="[
                      column.align === 'right' ? 'text-right tabular-nums' : 'whitespace-nowrap',
                      column.key === 'complete_id' ? 'text-slate-500' : '',
                      column.key === 'user_name' ? 'font-medium text-slate-800' : '',
                      column.key === 'added_by_name' || column.key === 'added_at' ? 'text-slate-600' : '',
                    ]"
                  >
                    {{ cellText(row, column.key) }}
                  </td>
                </template>
              </tr>
            </tbody>
            <tfoot v-if="result.count > 0" class="bg-slate-50 font-semibold text-slate-900">
              <tr>
                <td
                  v-for="cell in totalCells"
                  :key="cell.key"
                  :colspan="cell.span"
                  class="px-2.5 py-2"
                  :class="totalOf(cell.key) ? 'text-right tabular-nums' : ''"
                >
                  <template v-if="cell.label">Total </template>{{ totalOf(cell.key) }}
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>

      <div class="mt-2 rounded-lg bg-white px-4 py-2 text-center text-sm tabular-nums" data-testid="chr-summary-bottom">
        <span class="font-semibold text-slate-700">TOTAL</span>
        · Grams <span class="font-semibold text-inflow-700">{{ num(result.totals.grams) }}</span>
        · Purity <span class="font-semibold text-gold-700">{{ num(result.totals.purity) }}</span>
        · Amount <span class="font-semibold text-slate-900">{{ num(result.totals.amount) }}</span>
      </div>
    </LoadingOverlay>

    <SpecialPasswordDialog
      v-if="prompt"
      title="Completed History Report"
      :message="specialPasswordMessage('Completed History Report', !!props.source)"
      :confirm-label="prompt.exportAfter ? 'Load & export' : 'Load'"
      :submitting="isLoading"
      :error="promptError"
      @confirm="confirm"
      @cancel="cancel"
    />
  </div>
</template>
