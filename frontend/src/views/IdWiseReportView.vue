<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import { useTableColumns } from '@/lib/useTableColumns'
import { totalRow } from '@/lib/columnPrefs'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { Printer } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import StockReceiptSlip from '@/components/stock/StockReceiptSlip.vue'
import { stockReportsApi } from '@/lib/stockReportsApi'
import { formatDateTime } from '@/lib/date'
import { ApiError } from '@/lib/api'
import { useStockReceiptPrint } from '@/lib/stockReceiptPrint'
import { stockRowKey } from '@/lib/stockSource'
import { useAuthStore } from '@/stores/auth'
import type { IdWiseSource } from '@/lib/reportSources'
import type { IdWiseReportResult, IdWiseTransaction, StockSource } from '@/types'

/*
|--------------------------------------------------------------------------
| ID Wise Report — GET /stock/reports/id-wise?stock_id= (PR #33)
|--------------------------------------------------------------------------
| Given any stock row's id, traces it back to the parent lot and lists
| every child transaction drawn from that lot (rows whose stock_in_id
| points at it), alongside a received/consumed/balance reconciliation.
| Mirrors the legacy "Stock ID Wise details" screen as its own menu item.
|
| `transactions` holds the lot row itself plus every drawdown (ReportService
| selects stock_id = lot OR stock_in_id = lot), so any queried row is always
| in it.
|
| Printing: the header button prints the page as before; a row's button
| prints that transaction's legacy receipt (StockReceiptSlip) from the
| signed-in user's ledger, same as Transaction History's row button.
|
| The endpoint 404s for an unknown stock_id and 422s for a non-numeric one
| — both arrive as ApiError.message and are shown inline, same as every
| other report screen's error handling.
|--------------------------------------------------------------------------
*/

// Admin console (2026-11-24): its own source (GET /admin/reports/id-wise,
// any stock ID). A row's receipt is printed from the signed-in head's own
// ledger, so the console has no row print buttons (the page print stays).
const props = defineProps<{ source?: IdWiseSource }>()
const fetchReport = (stockId: number, source: StockSource) =>
  props.source ? props.source.fetch(stockId, source) : stockReportsApi.getIdWise(stockId, source)
const canPrintReceipts = computed(() => !props.source)

const stockIdInput = ref('')
// Stock In / GMS In / Numeric Wastage In entries are numbered separately
// (stock_in_details, 2026-12-10): ticked, the ID is one of those.
const isStockInEntry = ref(false)
const stockSource = computed<StockSource>(() => (isStockInEntry.value ? 'stock_in' : 'stock'))
const report = ref<IdWiseReportResult | null>(null)
const hasSearched = ref(false)
const isLoading = ref(false)
const loadError = ref('')

const ALL_COLUMNS: { key: string; label: string; locked?: boolean; pinned?: 'end' }[] = [
  { key: 'id', label: 'ID', locked: true },
  { key: 'item_name', label: 'Item' },
  { key: 'type', label: 'Type' },
  { key: 'entry_type', label: 'Entry Type' },
  { key: 'stock_type', label: 'Stock Type' },
  { key: 'grams', label: 'Grams' },
  { key: 'touch', label: 'Touch' },
  { key: 'wastage', label: 'Wastage' },
  { key: 'purity', label: 'Purity' },
  { key: 'given_by', label: 'Given By' },
  { key: 'given_to', label: 'Given To' },
  { key: 'remarks', label: 'Remarks' },
  { key: 'added_at', label: 'Added At' },
  { key: 'print', label: 'Print', pinned: 'end' },
]
const columns = computed(() => (canPrintReceipts.value ? ALL_COLUMNS : ALL_COLUMNS.filter((c) => c.key !== 'print')))
// The user's columns (2026-12-08), on screen and on the printed page.
const tableColumns = useTableColumns('id-wise', columns)
const totalCells = computed(() => totalRow(tableColumns.columns, ['grams', 'wastage', 'purity']))
const totalOf = (key: string) =>
  key === 'grams' || key === 'wastage' || key === 'purity' ? formatNumber(totals.value[key]) : ''

function formatNumber(value: number) {
  return Number.isFinite(value) ? value.toLocaleString(undefined, { maximumFractionDigits: 3 }) : '0'
}

const totals = computed(() => {
  const rows: IdWiseTransaction[] = report.value?.transactions ?? []
  return rows.reduce(
    (acc, row) => ({
      grams: acc.grams + row.grams,
      wastage: acc.wastage + row.wastage,
      purity: acc.purity + row.purity,
    }),
    { grams: 0, wastage: 0, purity: 0 },
  )
})

// Auto-search debounce — waits for a pause in typing (roughly enough to
// enter a 3-digit id) rather than firing on every keystroke. Manual submit
// (Enter / Search button) bypasses the wait and searches immediately.
const AUTO_SEARCH_DELAY_MS = 400
let autoSearchTimer: ReturnType<typeof setTimeout> | undefined

function parseStockId(): number | null {
  const value = stockIdInput.value.trim()
  if (!value) return null
  const id = Number(value)
  return Number.isInteger(id) ? id : null
}

async function runSearch(stockId: number) {
  if (isLoading.value) return

  isLoading.value = true
  loadError.value = ''
  try {
    report.value = await fetchReport(stockId, stockSource.value)
    hasSearched.value = true
  } catch (err) {
    report.value = null
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load the report.'
  } finally {
    isLoading.value = false
  }
}

function submitSearch() {
  if (autoSearchTimer) clearTimeout(autoSearchTimer)
  const stockId = parseStockId()
  if (stockId === null) {
    loadError.value = 'Enter a valid stock ID.'
    return
  }
  runSearch(stockId)
}

watch(stockIdInput, () => {
  if (autoSearchTimer) clearTimeout(autoSearchTimer)

  const stockId = parseStockId()
  if (stockId === null) {
    // Empty/incomplete input — clear any stale result quietly, no error.
    report.value = null
    hasSearched.value = false
    loadError.value = ''
    return
  }

  autoSearchTimer = setTimeout(() => runSearch(stockId), AUTO_SEARCH_DELAY_MS)
})

// Switching between the two numberings searches the typed ID again.
watch(isStockInEntry, () => {
  if (parseStockId() !== null) submitSearch()
})

onBeforeUnmount(() => {
  if (autoSearchTimer) clearTimeout(autoSearchTimer)
})

// ?stock_id= opens that stock at once (2026-11-25: the stock ID links on
// Item Change / Item Conversion Group History).
const route = useRoute()
onMounted(async () => {
  const fromQuery = route.query.stock_id
  if (typeof fromQuery !== 'string' || !/^\d+$/.test(fromQuery)) return
  // &source=stock_in: a Stock In entry's link (2026-12-10).
  isStockInEntry.value = route.query.source === 'stock_in'
  stockIdInput.value = fromQuery
  // Let the input watcher run first, then search now instead of after its delay.
  await nextTick()
  submitSearch()
})

function printReport() {
  window.print()
}

const auth = useAuthStore()
const { receipt, printingId, printReceipt } = useStockReceiptPrint()

function printRow(row: IdWiseTransaction) {
  if (auth.user) printReceipt(row.id, { userId: auth.user.user_id, name: auth.user.name }, null, row.source)
}

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader
      title="Stock ID Wise Details"
      description="Trace any stock ID back to its parent lot and every transaction drawn from it."
    />

    <BaseCard class="mb-3">
      <form class="flex flex-wrap items-end gap-3" @submit.prevent="submitSearch">
        <BaseInput
          v-model="stockIdInput"
          label="Stock ID"
          type="number"
          step="1"
          size="sm"
          placeholder="e.g. 112"
          class="max-w-xs"
        />
        <label class="flex h-8 items-center gap-2 text-sm text-slate-700" title="Stock In, GMS In and Numeric Wastage In entries have their own numbering">
          <input v-model="isStockInEntry" type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300 accent-ink-900" />
          Stock In entry
        </label>
        <BaseButton type="submit" :disabled="isLoading">
          {{ isLoading ? 'Searching…' : 'Search' }}
        </BaseButton>
      </form>
    </BaseCard>

    <p
      v-if="loadError"
      class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      {{ loadError }}
    </p>

    <template v-if="report">
      <div class="mb-3 grid gap-3 lg:grid-cols-2">
        <div class="rounded-lg border border-slate-200 bg-white p-4">
          <div class="mb-3 text-sm font-semibold text-slate-900">
            {{ report.stock_summary.source === 'stock_in' ? 'Stock In' : 'Lot' }} #{{ report.lot_details.lot_id }} — {{ report.lot_details.item_name }}
          </div>
          <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div>
              <dt class="text-xs text-slate-500">Original grams</dt>
              <dd class="text-base font-semibold tabular-nums text-slate-900">
                {{ formatNumber(report.lot_details.original_grams) }}
              </dd>
            </div>
            <div>
              <dt class="text-xs text-slate-500">Touch</dt>
              <dd class="text-base font-semibold tabular-nums text-slate-900">
                {{ formatNumber(report.lot_details.touch) }}
              </dd>
            </div>
            <div>
              <dt class="text-xs text-slate-500">Purity</dt>
              <dd class="text-base font-semibold tabular-nums text-slate-900">
                {{ formatNumber(report.lot_details.purity) }}
              </dd>
            </div>
            <div>
              <dt class="text-xs text-slate-500">Current balance</dt>
              <dd class="text-base font-semibold tabular-nums text-slate-900">
                {{ formatNumber(report.lot_details.current_balance) }}
              </dd>
            </div>
          </dl>
          <p class="mt-3 text-xs text-slate-500">
            Created by <span class="font-medium text-slate-700">{{ report.lot_details.lot_creator }}</span>
            on {{ formatDateTime(report.lot_details.added_at) }}
          </p>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-4">
          <div class="mb-3 text-sm font-semibold text-slate-900">Reconciliation</div>
          <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div>
              <dt class="text-xs text-slate-500">Received</dt>
              <dd class="text-base font-semibold tabular-nums text-slate-900">
                {{ formatNumber(report.quantity_summary.total_received) }}
              </dd>
            </div>
            <div>
              <dt class="text-xs text-slate-500">Consumed</dt>
              <dd class="text-base font-semibold tabular-nums text-slate-900">
                {{ formatNumber(report.quantity_summary.total_consumed) }}
              </dd>
            </div>
            <div>
              <dt class="text-xs text-slate-500">Reconciled balance</dt>
              <dd class="text-base font-semibold tabular-nums text-slate-900">
                {{ formatNumber(report.quantity_summary.reconciled_balance) }}
              </dd>
            </div>
            <div>
              <dt class="text-xs text-slate-500">Actual balance</dt>
              <dd class="text-base font-semibold tabular-nums text-slate-900">
                {{ formatNumber(report.quantity_summary.actual_balance) }}
              </dd>
            </div>
          </dl>
        </div>
      </div>

      <div class="mb-2 flex items-center justify-between">
        <h2 class="text-sm font-semibold text-slate-900">Stock Details</h2>
        <ColumnPicker :table="tableColumns" class="mr-2 ml-auto" />
        <button
          type="button"
          class="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
          aria-label="Print report"
          @click="printReport"
        >
          <Printer class="h-4 w-4" />
        </button>
      </div>

      <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
        <table class="min-w-full text-sm">
          <thead class="bg-slate-50">
            <tr class="text-xs font-semibold tracking-wide text-slate-500 uppercase">
              <th v-for="column in tableColumns.columns" :key="column.key" scope="col" class="px-3 py-2 text-left">
                {{ column.label }}
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-if="report.transactions.length === 0">
              <td :colspan="tableColumns.columns.length" class="px-4 py-8 text-center text-slate-500">
                No transactions have been drawn from this lot yet.
              </td>
            </tr>
            <tr v-for="row in report.transactions" :key="stockRowKey(row.source, row.id)" class="hover:bg-slate-50">
              <template v-for="column in tableColumns.columns" :key="column.key">
                <td v-if="column.key === 'id'" class="px-3 py-2 text-slate-500">{{ row.id }}</td>
                <td v-else-if="column.key === 'item_name'" class="px-3 py-2 text-slate-700">{{ row.item_name || '—' }}</td>
                <td v-else-if="column.key === 'type'" class="px-3 py-2 text-slate-700">{{ row.type }}</td>
                <td v-else-if="column.key === 'entry_type'" class="px-3 py-2 text-slate-700">{{ row.entry_type }}</td>
                <td v-else-if="column.key === 'stock_type'" class="px-3 py-2">
                  <span
                    class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                    :class="row.stock_type === 'IN' ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700'"
                  >
                    {{ row.stock_type }}
                  </span>
                </td>
                <td v-else-if="column.key === 'grams'" class="px-3 py-2 text-right tabular-nums text-slate-700">
                  {{ formatNumber(row.grams) }}
                </td>
                <td v-else-if="column.key === 'touch'" class="px-3 py-2 text-right tabular-nums text-slate-700">
                  {{ formatNumber(row.touch) }}
                </td>
                <td v-else-if="column.key === 'wastage'" class="px-3 py-2 text-right tabular-nums text-slate-700">
                  {{ formatNumber(row.wastage) }}
                </td>
                <td v-else-if="column.key === 'purity'" class="px-3 py-2 text-right font-semibold tabular-nums text-slate-900">
                  {{ formatNumber(row.purity) }}
                </td>
                <td v-else-if="column.key === 'given_by'" class="px-3 py-2 text-slate-700">{{ row.given_by || '—' }}</td>
                <td v-else-if="column.key === 'given_to'" class="px-3 py-2 text-slate-700">{{ row.given_to || '—' }}</td>
                <td v-else-if="column.key === 'remarks'" class="px-3 py-2 text-slate-500"><span class="block max-w-[18rem] truncate print:max-w-none print:whitespace-normal" :title="row.remarks || undefined">{{ row.remarks || '—' }}</span></td>
                <td v-else-if="column.key === 'added_at'" class="px-3 py-2 whitespace-nowrap text-slate-500">
                  {{ formatDateTime(row.added_at) }}
                </td>
                <td v-else-if="column.key === 'print'" class="px-3 py-2 text-center">
                  <button
                    type="button"
                    class="rounded-md p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 disabled:cursor-not-allowed disabled:opacity-40"
                    :aria-label="`Print transaction ${row.id}`"
                    :disabled="printingId !== null"
                    @click="printRow(row)"
                  >
                    <Printer class="h-4 w-4" :class="printingId === stockRowKey(row.source, row.id) ? 'animate-pulse' : ''" />
                  </button>
                </td>
              </template>
            </tr>
          </tbody>
          <tfoot v-if="report.transactions.length > 0" class="border-t border-slate-200 bg-slate-50">
            <tr class="font-semibold text-slate-900">
              <td
                v-for="cell in totalCells"
                :key="cell.key"
                :colspan="cell.span"
                class="px-3 py-2"
                :class="totalOf(cell.key) ? 'text-right tabular-nums' : ''"
              >
                <template v-if="cell.label">Total </template>{{ totalOf(cell.key) }}
              </td>
            </tr>
          </tfoot>
        </table>
      </div>
    </template>

    <p v-else-if="hasSearched === false && !loadError" class="text-sm text-slate-500">
      Enter a stock ID above to view its lot details and transaction lineage.
    </p>

    <StockReceiptSlip v-if="receipt" :receipt="receipt" />
  </div>
</template>
