<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { computed, onMounted, reactive, ref } from 'vue'
import { Download, Info, List, RefreshCw, Table2 } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseMultiSelect from '@/components/ui/BaseMultiSelect.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import DirectionTag from '@/components/ui/DirectionTag.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import CompanyLocked from '@/components/company/CompanyLocked.vue'
import SpecialPasswordDialog from '@/admin/components/SpecialPasswordDialog.vue'
import { specialPasswordMessage, useCompanyLoad } from '@/lib/companyPassword'
import { useTableColumns } from '@/lib/useTableColumns'
import { totalRow } from '@/lib/columnPrefs'
import {
  CUSTOMER_FITEM_COLUMNS,
  CUSTOMER_FITEM_ENTRY_COLUMNS,
  CUSTOMER_FITEM_TOTALS,
  customerFitemApi,
  customerFitemCsv,
  customerFitemEntriesCsv,
  customerFitemQuery,
  defaultCustomerFitemFilters,
  entriesOf,
  type CustomerFitemFilterValues,
} from '@/lib/customerFitem'
import { formatDateTime } from '@/lib/date'
import { downloadCsv, formatBalance } from '@/lib/rolesHistory'
import type { CustomerFitemSource } from '@/lib/reportSources'
import type {
  CustomerFitemEntry,
  CustomerFitemFigures,
  CustomerFitemResult,
  CustomerFitemRow,
  CustomerFitemSection,
  CustomerFitemSide,
} from '@/types'

/*
|--------------------------------------------------------------------------
| Customer FITEM — GET /stock/reports/customer-fitem (app, heads only),
| /admin/reports/customer-fitem (console), 2026-12-10
|--------------------------------------------------------------------------
| The legacy "Customer Fitem Report", a company group page. Per person, the
| FITEM items they were given (Out: users with "Customer f-item calculation
| (out)" on) and gave back (In: "(in)" on), Total Grams high to low. OUT /
| TOTAL / IN above and below; TOTAL = OUT − IN. The boxes' Grams include the
| wastage, as the legacy screen (agreed 2026-12-23). In the app only the
| signed-in head's own entries; in the console every head's.
|
| Filters as on the legacy screen: Items (FITEM items, several), Users (any of
| the listed people), From Date (the 1st of the month; empty = from the
| first entry), Date (today). ⓘ on a row lists that person's entries; the
| Details view lists every entry behind the figures. The legacy ✓ is left
| out (agreed).
|
| Every load needs the special password: opening the page, Search, Refresh
| and Export. The console passes its own `source`.
|--------------------------------------------------------------------------
*/

const PAGE_TITLE = 'Customer FITEM'

const props = defineProps<{ source?: CustomerFitemSource }>()

const source = computed<CustomerFitemSource>(() => props.source ?? { fetch: customerFitemApi.get })
const idWisePath = computed(() => (props.source ? '/admin/id-wise-report' : '/id-wise-report'))

const filters = reactive<CustomerFitemFilterValues>(defaultCustomerFitemFilters())

// The Items and Users lists come with each load: until the first, they're empty.
const itemOptions = computed(() =>
  (result.value?.items ?? []).map((i) => ({ value: i.item_id, label: i.item_name })),
)
const userOptions = computed(() =>
  (result.value?.users ?? []).map((u) => ({
    value: u.user_id,
    label: u.out && u.in ? u.name : `${u.name} (${u.out ? 'out' : 'in'} only)`,
  })),
)

const view = ref<'summary' | 'details'>('summary')

const { result, isLoading, loadError, prompt, promptError, requestLoad, confirm, cancel } =
  useCompanyLoad<CustomerFitemResult>({
    fetch: (specialPassword) => source.value.fetch(customerFitemQuery(filters), specialPassword),
    onLoaded: (data, exportAfter) => {
      if (!exportAfter) return
      const name = `customer-fitem${view.value === 'details' ? '-details' : ''}-${data.to_date}.csv`
      downloadCsv(
        view.value === 'details'
          ? customerFitemEntriesCsv(data, entryColumns.customKeys)
          : customerFitemCsv(data, tableColumns.customKeys),
        name,
      )
    },
  })

// The user's columns (2026-12-08): Out and In share one setup; Details its own.
const tableColumns = useTableColumns('customer-fitem', CUSTOMER_FITEM_COLUMNS)
const entryColumns = useTableColumns('customer-fitem-entries', CUSTOMER_FITEM_ENTRY_COLUMNS)
const totalCells = computed(() => totalRow(tableColumns.columns, [...CUSTOMER_FITEM_TOTALS]))

const sections = computed(() =>
  result.value
    ? ([
        { key: 'out', label: 'Out', data: result.value.out },
        { key: 'in', label: 'In', data: result.value.in },
      ] as { key: CustomerFitemSide; label: string; data: CustomerFitemSection }[])
    : [],
)

const summary = computed(() =>
  result.value
    ? ([
        { key: 'out', label: 'Out', figures: result.value.out },
        { key: 'total', label: 'Total', figures: result.value.total },
        { key: 'in', label: 'In', figures: result.value.in },
      ] as { key: 'out' | 'total' | 'in'; label: string; figures: CustomerFitemFigures }[])
    : [],
)
const FIGURE_LINES = [
  { key: 'grams_with_wastage', label: 'Grams' },
  { key: 'purity', label: 'Purity' },
  { key: 'wastage', label: 'Wastage' },
] as const

function num(value: string | null | undefined, places = 3): string {
  return formatBalance(value, places) || '0'
}

function rowCell(row: CustomerFitemRow, index: number, key: string): string {
  if (key === 'sno') return String(index + 1)
  if (key === 'name') return row.name
  if (key === 'entries') return String(row.entries)
  return num(row[key as 'grams' | 'purity' | 'wastage'])
}

function totalOf(section: CustomerFitemSection, key: string): string {
  return (CUSTOMER_FITEM_TOTALS as readonly string[]).includes(key) ? num(section[key as 'grams' | 'purity' | 'wastage']) : ''
}

function entryCell(entry: CustomerFitemEntry, key: keyof CustomerFitemEntry): string {
  switch (key) {
    case 'added_at':
      return formatDateTime(entry.added_at)
    case 'grams':
    case 'touch':
    case 'purity':
    case 'wastage':
      return num(entry[key])
    case 'mtouch':
      return entry.mtouch === null ? '—' : num(entry.mtouch)
    default:
      return String(entry[key] ?? '—')
  }
}

// ⓘ: one person's entries on one side.
const detailFor = ref<{ side: CustomerFitemSide; row: CustomerFitemRow } | null>(null)
const detailEntries = computed(() =>
  result.value && detailFor.value ? entriesOf(result.value, detailFor.value.side, detailFor.value.row.user_id) : [],
)

function clearFilters() {
  Object.assign(filters, defaultCustomerFitemFilters())
  requestLoad()
}

onMounted(() => requestLoad())

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader
      :title="PAGE_TITLE"
      :description="
        props.source
          ? 'FITEM given to (Out) and received back from (In) each customer, with grams, purity and wastage. Total = Out − In.'
          : 'FITEM you gave to (Out) and received back from (In) each customer, with grams, purity and wastage. Total = Out − In.'
      "
    >
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="requestLoad()">Refresh</BaseButton>
        <BaseButton :icon="Download" :disabled="!result || isLoading" @click="requestLoad(true)">Export</BaseButton>
      </template>
    </PageHeader>

    <BaseCard class="mb-3">
      <div class="grid gap-x-3 gap-y-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
        <BaseMultiSelect
          id="cf_item"
          v-model="filters.item_ids"
          label="Items"
          size="sm"
          placeholder="All FITEM items…"
          :options="itemOptions"
        />
        <BaseMultiSelect
          id="cf_users"
          v-model="filters.user_ids"
          label="Users"
          size="sm"
          placeholder="All users…"
          :options="userOptions"
        />
        <BaseInput id="cf_from_date" v-model="filters.from_date" label="From Date" type="date" size="sm" clearable />
        <BaseInput id="cf_to_date" v-model="filters.to_date" label="Date" type="date" size="sm" clearable />
        <!-- Compact: the buttons take the last free cells of the filter grid. -->
        <div class="flex flex-wrap items-end justify-end gap-2 sm:col-span-full xl:col-[span_2/-1] xl:self-end">
          <BaseButton variant="secondary" type="button" :disabled="isLoading" @click="clearFilters">Clear</BaseButton>
          <BaseButton type="button" :disabled="isLoading" @click="requestLoad()">{{ isLoading ? 'Loading…' : 'Search' }}</BaseButton>
        </div>
      </div>
      <p class="mt-2 text-xs text-slate-500">
        Leave From Date empty to start from the first entry, and Date empty for today. Out lists users with
        “Customer f-item calculation (out)” on; In, those with “(in)” on. Grams in the boxes include the wastage.
      </p>
    </BaseCard>

    <p v-if="loadError" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
      {{ loadError }}
    </p>

    <CompanyLocked v-if="!result" :page-title="PAGE_TITLE" :loading="isLoading" :prompting="!!prompt" @ask="requestLoad()" />

    <LoadingOverlay v-else :loading="isLoading">
      <div class="mb-3 grid gap-3 sm:grid-cols-3" data-testid="cf-summary-top">
        <div
          v-for="tile in summary"
          :key="tile.key"
          class="flex flex-wrap items-baseline justify-center gap-x-3 gap-y-0.5 rounded-lg border bg-white px-3 py-1.5 text-center"
          :class="tile.key === 'out' ? 'border-outflow-200' : tile.key === 'in' ? 'border-inflow-200' : 'border-slate-300 shadow-sm'"
        >
          <div
            class="text-xs font-semibold tracking-wide uppercase"
            :class="tile.key === 'out' ? 'text-outflow-700' : tile.key === 'in' ? 'text-inflow-700' : 'text-slate-700'"
          >
            {{ tile.label }}
          </div>
          <div v-for="line in FIGURE_LINES" :key="line.key" class="text-sm text-slate-700">
            <span class="mr-1">{{ line.label }}</span>
            <span
              class="font-figure font-semibold tabular-nums"
              :class="line.key === 'purity' ? 'text-gold-700' : line.key === 'wastage' ? 'text-red-600' : 'text-slate-900'"
            >{{ num(tile.figures[line.key]) }}</span>
          </div>
        </div>
      </div>

      <div class="mb-2 flex flex-wrap items-center gap-2">
        <BaseButton
          variant="secondary"
          :icon="view === 'summary' ? List : Table2"
          data-testid="cf-view-toggle"
          @click="view = view === 'summary' ? 'details' : 'summary'"
        >
          {{ view === 'summary' ? 'Details report' : 'Back to summary' }}
        </BaseButton>
        <span class="text-xs text-slate-500">
          {{ view === 'summary' ? 'Every entry behind these figures.' : `${result.entries.length} entries, newest first.` }}
        </span>
        <ColumnPicker v-if="view === 'summary'" :table="tableColumns" class="ml-auto" />
        <ColumnPicker v-else :table="entryColumns" class="ml-auto" />
      </div>

      <!-- Summary: the Out and In tables, a row per person. -->
      <div v-if="view === 'summary'" class="grid items-start gap-3 xl:grid-cols-2">
        <section
          v-for="section in sections"
          :key="section.key"
          class="overflow-hidden rounded-lg border border-slate-200 bg-white"
          :aria-labelledby="`cf_${section.key}_title`"
          :data-testid="`cf-${section.key}`"
        >
          <div class="flex items-center gap-3 border-b border-slate-200 px-3 py-2">
            <h3 :id="`cf_${section.key}_title`" class="text-sm font-semibold">
              <DirectionTag :direction="section.key" />
            </h3>
            <span class="rounded bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums text-slate-600">
              {{ section.data.count }}
            </span>
          </div>
          <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-[13px]">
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
                <tr v-if="section.data.count === 0">
                  <td :colspan="tableColumns.columns.length" class="px-2.5 py-8 text-center text-sm text-slate-500">
                    No {{ section.label }} entries for these filters.
                  </td>
                </tr>
                <tr v-for="(row, index) in section.data.rows" :key="row.user_id" class="hover:bg-slate-50">
                  <template v-for="column in tableColumns.columns" :key="column.key">
                    <td v-if="column.key === 'actions'" class="px-2.5 py-1 text-right">
                      <button
                        type="button"
                        class="rounded p-1 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                        :aria-label="`${row.name}'s ${section.label} entries`"
                        :title="`${row.name}'s ${section.label} entries`"
                        @click="detailFor = { side: section.key, row }"
                      >
                        <Info class="h-4 w-4" aria-hidden="true" />
                      </button>
                    </td>
                    <td
                      v-else
                      class="px-2.5 py-1.5"
                      :class="[
                        column.align === 'right' ? 'text-right font-figure tabular-nums' : 'whitespace-nowrap',
                        column.key === 'name' ? 'font-medium text-slate-800' : '',
                        column.key === 'sno' || column.key === 'entries' ? 'text-slate-500' : '',
                      ]"
                    >
                      {{ rowCell(row, index, String(column.key)) }}
                    </td>
                  </template>
                </tr>
              </tbody>
              <tfoot v-if="section.data.count > 0" class="bg-slate-50 font-semibold text-slate-900">
                <tr>
                  <td
                    v-for="cell in totalCells"
                    :key="cell.key"
                    :colspan="cell.span"
                    class="px-2.5 py-2"
                    :class="totalOf(section.data, cell.key) ? 'text-right font-figure tabular-nums' : ''"
                  >
                    <template v-if="cell.label">Total </template>{{ totalOf(section.data, cell.key) }}
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
        </section>
      </div>

      <!-- Details: every entry behind the figures. -->
      <section v-else class="overflow-hidden rounded-lg border border-slate-200 bg-white" data-testid="cf-details">
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-[13px]">
            <thead class="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
              <tr>
                <th
                  v-for="column in entryColumns.columns"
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
              <tr v-if="result.entries.length === 0">
                <td :colspan="entryColumns.columns.length" class="px-2.5 py-8 text-center text-sm text-slate-500">
                  No entries for these filters.
                </td>
              </tr>
              <tr v-for="entry in result.entries" :key="`${entry.source}-${entry.id}`" class="hover:bg-slate-50">
                <template v-for="column in entryColumns.columns" :key="column.key">
                  <td v-if="column.key === 'side'" class="px-2.5 py-1.5">
                    <DirectionTag :direction="entry.side" variant="pill" />
                  </td>
                  <td v-else-if="column.key === 'id'" class="px-2.5 py-1.5 text-right font-figure tabular-nums">
                    <RouterLink
                      v-if="entry.source === 'stock'"
                      :to="{ path: idWisePath, query: { stock_id: String(entry.id) } }"
                      class="text-slate-700 underline decoration-slate-300 underline-offset-2 hover:text-slate-900"
                      :title="`Open stock #${entry.id} in ID Wise`"
                    >{{ entry.id }}</RouterLink>
                    <span v-else class="text-slate-500" title="A Stock In entry: not in ID Wise">{{ entry.id }}</span>
                  </td>
                  <td
                    v-else
                    class="px-2.5 py-1.5"
                    :class="[
                      column.align === 'right' ? 'text-right font-figure tabular-nums' : 'whitespace-nowrap',
                      column.key === 'user_name' ? 'font-medium text-slate-800' : '',
                      column.key === 'added_at' || column.key === 'remarks' ? 'text-slate-600' : '',
                    ]"
                  >
                    {{ entryCell(entry, column.key) }}
                  </td>
                </template>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <div class="mt-2 grid gap-3 sm:grid-cols-3" data-testid="cf-summary-bottom">
        <div v-for="tile in summary" :key="tile.key" class="rounded-lg bg-white px-4 py-2 text-center text-sm text-slate-700">
          <div class="text-xs font-semibold tracking-wide uppercase">{{ tile.label }}</div>
          <div v-for="line in FIGURE_LINES" :key="line.key">
            <span class="mr-1">{{ line.label }}</span>
            <span
              class="font-figure font-semibold tabular-nums"
              :class="line.key === 'purity' ? 'text-gold-700' : line.key === 'wastage' ? 'text-red-600' : 'text-slate-900'"
            >{{ num(tile.figures[line.key]) }}</span>
          </div>
        </div>
      </div>
    </LoadingOverlay>

    <!-- ⓘ: one person's entries. -->
    <BaseModal
      v-if="detailFor"
      :title="`${detailFor.row.name} · ${detailFor.side === 'out' ? 'Out' : 'In'}`"
      max-width="max-w-4xl"
      @close="detailFor = null"
    >
      <div class="overflow-x-auto" data-testid="cf-person-entries">
        <table class="min-w-full divide-y divide-slate-200 text-[13px]">
          <thead class="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
            <tr>
              <th scope="col" class="px-2.5 py-2 text-left">Date</th>
              <th scope="col" class="px-2.5 py-2 text-left">Item</th>
              <th scope="col" class="px-2.5 py-2 text-right">Stock ID</th>
              <th scope="col" class="px-2.5 py-2 text-right">Grams</th>
              <th scope="col" class="px-2.5 py-2 text-right">Touch</th>
              <th scope="col" class="px-2.5 py-2 text-right">MTouch</th>
              <th scope="col" class="px-2.5 py-2 text-right">Purity</th>
              <th scope="col" class="px-2.5 py-2 text-right">Wastage</th>
              <th scope="col" class="px-2.5 py-2 text-left">Remarks</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="entry in detailEntries" :key="`${entry.source}-${entry.id}`">
              <td class="px-2.5 py-1.5 whitespace-nowrap text-slate-600">{{ entryCell(entry, 'added_at') }}</td>
              <td class="px-2.5 py-1.5 whitespace-nowrap">{{ entry.item_name }}</td>
              <td class="px-2.5 py-1.5 text-right font-figure tabular-nums">
                <RouterLink
                  v-if="entry.source === 'stock'"
                  :to="{ path: idWisePath, query: { stock_id: String(entry.id) } }"
                  class="text-slate-700 underline decoration-slate-300 underline-offset-2 hover:text-slate-900"
                >{{ entry.id }}</RouterLink>
                <span v-else class="text-slate-500">{{ entry.id }}</span>
              </td>
              <td class="px-2.5 py-1.5 text-right font-figure tabular-nums">{{ entryCell(entry, 'grams') }}</td>
              <td class="px-2.5 py-1.5 text-right font-figure tabular-nums">{{ entryCell(entry, 'touch') }}</td>
              <td class="px-2.5 py-1.5 text-right font-figure tabular-nums">{{ entryCell(entry, 'mtouch') }}</td>
              <td class="px-2.5 py-1.5 text-right font-figure tabular-nums">{{ entryCell(entry, 'purity') }}</td>
              <td class="px-2.5 py-1.5 text-right font-figure tabular-nums">{{ entryCell(entry, 'wastage') }}</td>
              <td class="px-2.5 py-1.5 text-slate-600"><span class="block max-w-[18rem] truncate print:max-w-none print:whitespace-normal" :title="entry.remarks || undefined">{{ entry.remarks ?? '—' }}</span></td>
            </tr>
          </tbody>
          <tfoot class="bg-slate-50 font-semibold text-slate-900">
            <tr>
              <td colspan="3" class="px-2.5 py-2">Total · {{ detailFor.row.entries }} entries</td>
              <td class="px-2.5 py-2 text-right font-figure tabular-nums">{{ num(detailFor.row.grams) }}</td>
              <td colspan="2"></td>
              <td class="px-2.5 py-2 text-right font-figure tabular-nums">{{ num(detailFor.row.purity) }}</td>
              <td class="px-2.5 py-2 text-right font-figure tabular-nums">{{ num(detailFor.row.wastage) }}</td>
              <td></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </BaseModal>

    <SpecialPasswordDialog
      v-if="prompt"
      :title="PAGE_TITLE"
      :message="specialPasswordMessage(PAGE_TITLE, !!props.source)"
      :confirm-label="prompt.exportAfter ? 'Load & export' : 'Load'"
      :submitting="isLoading"
      :error="promptError"
      @confirm="confirm"
      @cancel="cancel"
    />
  </div>
</template>
