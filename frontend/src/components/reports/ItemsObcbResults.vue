<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import DirectionTag from '@/components/ui/DirectionTag.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import StockIdCell from '@/components/stock/StockIdCell.vue'
import { recordFields, totalRow } from '@/lib/columnPrefs'
import type { TableColumnsOf } from '@/lib/useTableColumns'
import { ApiError } from '@/lib/api'
import { formatDateTime } from '@/lib/date'
import {
  ITEMS_OBCB_TOTAL_KEYS,
  itemText,
  movesItem,
  numbered,
  obcbFigure,
  obcbTotals,
  reportHeading,
  rowTone,
  startsGroup,
  type ItemsObcbFilters,
  type ItemsObcbListRow,
} from '@/lib/itemsObcb'
import type { DataTableColumn, ItemsObcbQuery, ItemsObcbResult, ItemsObcbRow } from '@/types'

/*
| One Items OB & CB result (lib/itemsObcb.ts, legacy layout 2026-12-22): the
| "Report: …" heading with the Total count, the table with a Total row
| (Grams, Purity of the LOADED rows, as the legacy screen) above and below,
| Load More, and the server CSV export of every matching row. The app shows
| one (the signed-in head); the console one per head, titled with its name.
|
| Runs again whenever `runKey` changes (a filter changed).
*/

const PAGE_SIZE = 50

const props = defineProps<{
  fetch: (query: ItemsObcbQuery) => Promise<ItemsObcbResult>
  exportCsv: (query: ItemsObcbFilters & { columns?: string }) => Promise<void>
  // The filters (head_id included in the console).
  query: ItemsObcbFilters
  runKey: number
  // The shared column setup (the page owns it, for the print).
  table: TableColumnsOf<DataTableColumn<ItemsObcbListRow>>
  // Whose ledger and which item, for the heading.
  who: string | null
  itemName: string | null
  // The head's name, in the console; shows a heading with its own Export.
  title?: string
}>()

const emit = defineEmits<{ loading: [isLoading: boolean] }>()

const rows = ref<ItemsObcbRow[]>([])
const totalCount = ref(0)
const pageNo = ref(1)
const hasSearched = ref(false)
const isLoading = ref(false)
const isLoadingMore = ref(false)
const isExporting = ref(false)
const loadError = ref('')

const hasMore = computed(() => rows.value.length < totalCount.value)
const listRows = computed(() => numbered(rows.value))
const totals = computed(() => obcbTotals(rows.value))
const columns = computed(() => props.table.columns)
const totalCells = computed(() => totalRow(columns.value, [...ITEMS_OBCB_TOTAL_KEYS]))
const heading = computed(() => reportHeading(props.who, props.itemName))

function totalOf(key: string): string {
  return key === 'grams' || key === 'purity' ? obcbFigure(totals.value[key]) : ''
}

// Grams and the balances stand out, as on the legacy screen.
const STRONG = new Set(['grams', 'ob_grams', 'cb_grams', 'ob_purity', 'cb_purity'])

function rowClass(row: ItemsObcbRow, index: number): string[] {
  const tone = rowTone(row)
  return [
    tone === 'out' ? 'bg-outflow-50' : tone === 'in' ? 'bg-inflow-50' : 'bg-white',
    movesItem(row) ? 'italic' : '',
    startsGroup(rows.value, index) && index > 0 ? 'border-t-2 border-t-slate-500' : '',
  ]
}

// A request that comes back after a newer one started is dropped.
let requestId = 0

async function runSearch() {
  const id = ++requestId
  isLoading.value = true
  emit('loading', true)
  loadError.value = ''
  try {
    const result = await props.fetch({ ...props.query, page_size: PAGE_SIZE, page_no: 1 })
    if (id !== requestId) return
    rows.value = result.records
    totalCount.value = result.total_count
    pageNo.value = 1
    hasSearched.value = true
  } catch (err) {
    if (id !== requestId) return
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load the report.'
  } finally {
    if (id === requestId) isLoading.value = false
    emit('loading', false)
  }
}

async function loadMore() {
  if (!hasMore.value || isLoadingMore.value || isLoading.value) return
  const id = requestId
  isLoadingMore.value = true
  loadError.value = ''
  try {
    const next = pageNo.value + 1
    const result = await props.fetch({ ...props.query, page_size: PAGE_SIZE, page_no: next })
    if (id !== requestId) return
    rows.value = [...rows.value, ...result.records]
    totalCount.value = result.total_count
    pageNo.value = next
  } catch (err) {
    if (id !== requestId) return
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load more rows.'
  } finally {
    isLoadingMore.value = false
  }
}

// The CSV covers every matching row, not just the pages loaded so far.
async function exportCsv() {
  if (isExporting.value) return
  isExporting.value = true
  loadError.value = ''
  try {
    // The Item column carries both item fields of the file; Sno. isn't one.
    const columns = recordFields(
      props.table.customKeys?.filter((key) => key !== 'sno'),
      { item_name: ['item_name', 'to_item_name'] },
    )
    await props.exportCsv({ ...props.query, columns })
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to export the report.'
  } finally {
    isExporting.value = false
  }
}

watch(() => props.runKey, runSearch, { immediate: true })

defineExpose({ exportCsv, isExporting })
</script>

<template>
  <section :class="title ? 'rounded-lg border border-slate-200 bg-white p-3' : ''" data-testid="items-obcb-section">
    <header v-if="title" class="mb-2 flex items-center justify-between gap-2">
      <h2 class="text-sm font-semibold text-slate-900">{{ title }}</h2>
      <BaseButton variant="secondary" type="button" :disabled="isExporting || isLoading" @click="exportCsv">
        {{ isExporting ? 'Exporting…' : 'Export' }}
      </BaseButton>
    </header>

    <p v-if="loadError" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
      {{ loadError }}
    </p>

    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
      <p class="flex flex-wrap items-center gap-2 text-sm">
        <span class="font-semibold text-slate-800">{{ heading }}</span>
        <span
          v-if="hasSearched"
          class="rounded bg-slate-100 px-2 py-0.5 font-figure text-xs font-semibold text-slate-700"
          data-testid="items-obcb-count"
        >Total: {{ totalCount }}</span>
      </p>
      <ColumnPicker :table="table" />
    </div>

    <LoadingOverlay :loading="isLoading && hasSearched">
      <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <table class="min-w-full text-[13px]">
          <thead class="bg-slate-50">
            <tr class="border-b border-slate-200" data-testid="items-obcb-total">
              <td
                v-for="cell in totalCells"
                :key="cell.key || 'label'"
                :colspan="cell.span"
                class="px-2 py-1.5 text-right font-figure font-semibold whitespace-nowrap text-slate-800"
              >
                <template v-if="cell.label">Total<template v-if="cell.key"> {{ totalOf(cell.key) }}</template></template>
                <template v-else>{{ totalOf(cell.key) }}</template>
              </td>
            </tr>
            <tr>
              <th
                v-for="column in columns"
                :key="String(column.key)"
                scope="col"
                class="px-2 py-1.5 text-xs font-semibold tracking-wide whitespace-nowrap text-slate-500 uppercase"
                :class="column.align === 'right' ? 'text-right' : 'text-left'"
              >
                {{ column.label }}
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-200">
            <tr v-if="listRows.length === 0">
              <td :colspan="columns.length" class="px-2.5 py-4 text-center text-sm text-slate-500">
                {{ isLoading ? 'Loading…' : 'No stock movements match these filters.' }}
              </td>
            </tr>
            <tr v-for="(row, index) in listRows" :key="`${row.source}-${row.stock_id}`" :class="rowClass(row, index)">
              <td
                v-for="column in columns"
                :key="String(column.key)"
                class="px-2 py-1 text-slate-700"
                :class="column.align === 'right' ? 'text-right font-figure tabular-nums whitespace-nowrap' : ''"
              >
                <StockIdCell v-if="column.key === 'stock_id'" :id="row.stock_id" :source="row.source" />
                <span v-else-if="column.key === 'added_at'" class="whitespace-nowrap">{{ formatDateTime(row.added_at) }}</span>
                <DirectionTag
                  v-else-if="column.key === 'stock_type' && rowTone(row)"
                  :direction="rowTone(row)!"
                  variant="pill"
                >{{ row.stock_type }}</DirectionTag>
                <span v-else-if="column.key === 'entry_type'" class="text-xs whitespace-nowrap text-slate-600">{{ row.entry_type }}</span>
                <span v-else-if="column.key === 'item_name'" class="whitespace-nowrap">{{ itemText(row) }}</span>
                <span
                  v-else-if="column.key === 'remarks'"
                  class="block max-w-[18rem] truncate text-slate-500 print:max-w-none print:whitespace-normal"
                  :title="row.remarks || undefined"
                >{{ row.remarks || '—' }}</span>
                <span v-else-if="column.align === 'right'" :class="STRONG.has(String(column.key)) ? 'font-semibold text-slate-900' : ''">
                  {{ obcbFigure(row[column.key as keyof ItemsObcbRow] as number) }}
                </span>
                <span v-else class="whitespace-nowrap">{{ row[column.key] }}</span>
              </td>
            </tr>
          </tbody>
          <tfoot v-if="listRows.length > 10" class="border-t border-slate-200 bg-slate-50">
            <tr>
              <td
                v-for="cell in totalCells"
                :key="cell.key || 'label'"
                :colspan="cell.span"
                class="px-2 py-1.5 text-right font-figure font-semibold whitespace-nowrap text-slate-800"
              >
                <template v-if="cell.label">Total<template v-if="cell.key"> {{ totalOf(cell.key) }}</template></template>
                <template v-else>{{ totalOf(cell.key) }}</template>
              </td>
            </tr>
          </tfoot>
        </table>
      </div>
    </LoadingOverlay>

    <div v-if="hasMore" class="mt-2 flex justify-center">
      <BaseButton variant="secondary" type="button" :loading="isLoadingMore" :disabled="isLoadingMore || isLoading" @click="loadMore">
        Load More
      </BaseButton>
    </div>
  </section>
</template>
