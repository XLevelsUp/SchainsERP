<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import { useTableColumns } from '@/lib/useTableColumns'
import { totalRow } from '@/lib/columnPrefs'
import { WASTAGE_COLUMNS, WASTAGE_TOTALS } from '@/lib/wastageReport'
import type { WastageRow } from '@/types'
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute } from 'vue-router'
import { Download, RefreshCw } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import { ApiError } from '@/lib/api'
import { formatDateOnly, formatDateTime, todayDateInputValue } from '@/lib/date'
import { downloadCsv } from '@/lib/rolesHistory'
import { queryDate, queryId } from '@/lib/routeQuery'
import {
  WASTAGE_TITLES,
  defaultWastageItemId,
  wastageCsv,
  wastageFigure,
  wastageItems,
  wastageReportApi,
} from '@/lib/wastageReport'
import { itemsApi } from '@/lib/itemsApi'
import { STOCK_IN_TAG, idWiseQuery } from '@/lib/stockSource'
import type { WastageReportSource } from '@/lib/reportSources'
import type { Item, WastageKind, WastageReportResult } from '@/types'

/*
|--------------------------------------------------------------------------
| Wastage Report / Gold Wastage Report — GET /stock/reports/wastage |
| gold-wastage (app, heads only), /admin/reports/… (console), 2026-12-03
|--------------------------------------------------------------------------
| The legacy screens: the stock entries carrying wastage over a date range
| (today on opening; empty To Date = one day), OUT and IN side by side,
| OUT / TOTAL / IN (TOTAL = OUT − IN) above and below.
|  - Wastage Report: the FITEM items; Wastage = Grams × (Touch − MTouch).
|  - Gold Wastage Report: the other items, GOLD picked on opening; Wastage
|    Purity = what the entry added to purity.
| Closing Stock's ⓘ opens these on its day (?from_date&to_date). The
| console passes its own `source`; stock IDs open its ID Wise.
|--------------------------------------------------------------------------
*/
const props = defineProps<{
  kind: WastageKind
  source?: WastageReportSource
}>()

const route = useRoute()
const isConsole = computed(() => !!props.source)
const source = computed<WastageReportSource>(
  () => props.source ?? { fetch: wastageReportApi.get, loadItems: () => itemsApi.list() },
)
const title = computed(() => WASTAGE_TITLES[props.kind])
const prefix = computed(() => (props.kind === 'fitem' ? 'ws' : 'gw'))
const idWisePath = computed(() => (isConsole.value ? '/admin/id-wise-report' : '/id-wise-report'))

const linkedFrom = queryDate(route.query.from_date)
const linkedTo = queryDate(route.query.to_date)
const filters = reactive<{ item_id: number | null; from_date: string; to_date: string }>({
  item_id: queryId(route.query.item_id),
  from_date: linkedFrom ?? todayDateInputValue(),
  to_date: linkedTo ?? linkedFrom ?? todayDateInputValue(),
})

const items = ref<Item[]>([])
const reportItems = computed(() => wastageItems(props.kind, items.value))
// GET /items is already in Orders No order; don't re-sort.
const itemOptions = computed(() => [
  { value: null, label: props.kind === 'fitem' ? 'Every FITEM item' : 'Every item' },
  ...reportItems.value.map((i) => ({ value: i.item_id as number | null, label: i.item_name })),
])

async function reloadItems() {
  items.value = await source.value.loadItems()
}

const result = ref<WastageReportResult | null>(null)
const isLoading = ref(false)
const loadError = ref('')
let seq = 0

async function runSearch() {
  const mine = ++seq
  isLoading.value = true
  loadError.value = ''
  try {
    const data = await source.value.fetch(props.kind, {
      item_id: filters.item_id,
      from_date: filters.from_date || undefined,
      to_date: filters.to_date || undefined,
    })
    if (mine !== seq) return
    result.value = data
  } catch (err) {
    if (mine !== seq) return
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load the report.'
  } finally {
    if (mine === seq) isLoading.value = false
  }
}

function exportCsv() {
  if (result.value) downloadCsv(wastageCsv(result.value, tableColumns.customKeys), `${props.kind === 'fitem' ? 'wastage' : 'gold-wastage'}-report.csv`)
}

// The user's columns (2026-12-08): one setup for OUT and IN, per report.
const tableColumns = useTableColumns(props.kind === 'fitem' ? 'wastage-report' : 'gold-wastage-report', WASTAGE_COLUMNS)
const totalCells = computed(() => totalRow(tableColumns.columns, Object.keys(WASTAGE_TOTALS)))
function totalOf(data: Record<'grams' | 'purity' | 'wastage' | 'wastage_purity', string>, key: string): string {
  const figure = WASTAGE_TOTALS[key as keyof WastageRow]
  return figure ? wastageFigure(data[figure]) : ''
}
function cellText(row: WastageRow, key: keyof WastageRow): string {
  switch (key) {
    case 'item_name':
    case 'given_by':
    case 'given_to':
      return String(row[key] ?? '')
    case 'remarks':
      return row.remarks || '—'
    case 'added_at':
      return formatDateTime(row.added_at)
    case 'mtouch':
      return row.mtouch === null ? '' : wastageFigure(row.mtouch)
    default:
      return wastageFigure(String(row[key]))
  }
}
const CELL_CLASSES: Partial<Record<keyof WastageRow, string>> = {
  item_name: 'font-medium whitespace-nowrap text-slate-800',
  mtouch: 'text-slate-600',
  wastage_purity: 'font-medium',
  given_by: 'whitespace-nowrap',
  given_to: 'whitespace-nowrap',
  remarks: 'text-slate-500',
  added_at: 'whitespace-nowrap text-slate-600',
}

const sections = computed(() =>
  result.value
    ? ([
        { key: 'out', label: 'OUT', data: result.value.out },
        { key: 'in', label: 'IN', data: result.value.in },
      ] as const)
    : [],
)

const summary = computed(() => {
  const r = result.value
  if (!r) return []
  return [
    { key: 'out', label: 'OUT', figures: r.out },
    { key: 'total', label: 'TOTAL', figures: r.total },
    { key: 'in', label: 'IN', figures: r.in },
  ] as const
})

const figureLines = [
  { key: 'grams', label: 'Grams' },
  { key: 'purity', label: 'Purity' },
  { key: 'wastage', label: 'Wastage' },
  { key: 'wastage_purity', label: 'Wastage Purity' },
] as const

const shownRange = computed(() => {
  const r = result.value
  if (!r) return ''
  const from = formatDateOnly(r.from_date)
  const to = formatDateOnly(r.to_date)
  return from === to ? from : `${from} to ${to}`
})

onMounted(async () => {
  try {
    await reloadItems()
  } catch {
    // Non-fatal: the Item filter just offers no options.
  }
  // The Gold Wastage page opens on GOLD unless the link picked an item.
  if (filters.item_id === null && !route.query.item_id) filters.item_id = defaultWastageItemId(props.kind, items.value)
  runSearch()
})

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader
      :title="title"
      :description="
        kind === 'fitem'
          ? 'FITEM entries carrying wastage: wastage = grams × (touch − MTouch).'
          : 'Entries of the other items carrying wastage, with the purity it added.'
      "
    >
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="runSearch">Refresh</BaseButton>
        <BaseButton :icon="Download" :disabled="!result || isLoading" @click="exportCsv">Export</BaseButton>
      </template>
    </PageHeader>

    <BaseCard class="mb-3">
      <div class="grid gap-3 sm:grid-cols-3">
        <BaseSelect
          :id="`${prefix}_item`"
          v-model="filters.item_id"
          label="Item"
          size="sm"
          :options="itemOptions"
          :reload="reloadItems"
        />
        <BaseInput :id="`${prefix}_from_date`" v-model="filters.from_date" label="From Date" type="date" size="sm" clearable />
        <BaseInput :id="`${prefix}_to_date`" v-model="filters.to_date" label="To Date" type="date" size="sm" clearable />
      </div>
      <p class="mt-2 text-xs text-slate-500">Empty From Date = today; leave To Date empty for a single day.</p>
      <div class="mt-2 flex justify-end">
        <BaseButton type="button" :disabled="isLoading" :data-testid="`${prefix}-search`" @click="runSearch">
          {{ isLoading ? 'Loading…' : 'Search' }}
        </BaseButton>
      </div>
    </BaseCard>

    <p v-if="loadError" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
      {{ loadError }}
    </p>

    <p v-if="!result && isLoading" class="py-6 text-center text-sm text-slate-500">Loading…</p>

    <LoadingOverlay v-if="result" :loading="isLoading">
      <div class="mb-3 flex flex-wrap items-baseline gap-x-3 gap-y-1">
        <h2 class="text-base font-semibold text-slate-900" :data-testid="`${prefix}-title`">{{ title }}</h2>
        <span class="text-xs text-slate-500">
          {{ shownRange }} · {{ result.out.count + result.in.count }} entries
          <template v-if="isLoading"> · refreshing…</template>
        </span>
      </div>

      <div class="mb-3 grid gap-3 sm:grid-cols-3" :data-testid="`${prefix}-summary-top`">
        <div
          v-for="tile in summary"
          :key="tile.key"
          class="flex flex-wrap items-baseline justify-center gap-x-3 gap-y-0.5 rounded-lg border bg-white px-3 py-1.5 text-center"
          :class="
            tile.key === 'out' ? 'border-outflow-200' : tile.key === 'in' ? 'border-inflow-200' : 'border-slate-300 shadow-sm'
          "
        >
          <div
            class="text-xs font-semibold tracking-wide uppercase"
            :class="tile.key === 'out' ? 'text-outflow-700' : tile.key === 'in' ? 'text-inflow-700' : 'text-slate-700'"
          >
            {{ kind === 'fitem' ? `FITEM ${tile.label}` : tile.label }}
          </div>
          <div v-for="line in figureLines" :key="line.key" class="text-sm tabular-nums text-slate-700">
            <span class="mr-1">{{ line.label }}</span>
            <span class="font-semibold" :class="line.key === 'purity' ? 'text-gold-700' : 'text-slate-900'">
              {{ wastageFigure(tile.figures[line.key]) }}
            </span>
          </div>
        </div>
      </div>

      <div class="mb-2 flex justify-end">
        <ColumnPicker :table="tableColumns" />
      </div>

      <div class="grid items-start gap-3 2xl:grid-cols-2">
        <section
          v-for="section in sections"
          :key="section.key"
          class="overflow-hidden rounded-lg border border-slate-200 bg-white"
          :aria-labelledby="`${prefix}_${section.key}_title`"
          :data-testid="`${prefix}-${section.key}`"
        >
          <div class="flex items-center gap-3 border-b border-slate-200 px-3 py-2">
            <h3
              :id="`${prefix}_${section.key}_title`"
              class="text-sm font-semibold"
              :class="section.key === 'out' ? 'text-outflow-700' : 'text-inflow-700'"
            >
              {{ section.label }}
            </h3>
            <span class="ml-auto rounded bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums text-slate-600">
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
                  <td :colspan="tableColumns.columns.length" class="px-2.5 py-8 text-center text-sm text-slate-500">No entries with wastage.</td>
                </tr>
                <tr v-for="row in section.data.rows" :key="`${row.source}-${row.id}`" class="hover:bg-slate-50">
                  <template v-for="column in tableColumns.columns" :key="column.key">
                    <td v-if="column.key === 'id'" class="px-2.5 py-1.5 whitespace-nowrap tabular-nums">
                      <!-- Stock In entries open in ID Wise too, by source (2026-12-10). -->
                      <RouterLink
                        :to="{ path: idWisePath, query: idWiseQuery(row.id, row.source) }"
                        class="font-medium text-gold-700 hover:underline"
                      >
                        {{ row.id }}
                      </RouterLink>
                      <span v-if="row.source === 'stock_in'" class="ml-1 text-[11px] text-slate-400" title="A Stock In entry (its own numbering)">{{ STOCK_IN_TAG }}</span>
                    </td>
                    <td
                      v-else
                      class="px-2.5 py-1.5"
                      :class="[column.align === 'right' ? 'text-right tabular-nums' : '', CELL_CLASSES[column.key]]"
                    >
                      <!-- Remarks stay one line, full text on hover and in print (2026-12-15 rule). -->
                      <span
                        v-if="column.key === 'remarks'"
                        class="block max-w-[18rem] truncate print:max-w-none print:whitespace-normal"
                        :title="row.remarks || undefined"
                        >{{ cellText(row, column.key) }}</span
                      >
                      <template v-else>{{ cellText(row, column.key) }}</template>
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
                    :class="totalOf(section.data, cell.key) ? 'text-right tabular-nums' : ''"
                  >
                    <template v-if="cell.label">Total </template>{{ totalOf(section.data, cell.key) }}
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
        </section>
      </div>

      <div class="mt-2 grid gap-3 sm:grid-cols-3" :data-testid="`${prefix}-summary-bottom`">
        <div v-for="tile in summary" :key="tile.key" class="rounded-lg bg-white px-4 py-2 text-center text-sm tabular-nums">
          <span class="font-semibold text-slate-700">{{ tile.label }}</span>
          <template v-for="line in figureLines" :key="line.key">
            · {{ line.label }} <span class="font-semibold text-slate-900">{{ wastageFigure(tile.figures[line.key]) }}</span>
          </template>
        </div>
      </div>
    </LoadingOverlay>
  </div>
</template>
