<script setup lang="ts">
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import { useTableColumns } from '@/lib/useTableColumns'
import { arrangeFields, totalRow } from '@/lib/columnPrefs'
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Printer, Eye, EyeOff, RefreshCw } from 'lucide-vue-next'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import DirectionTag from '@/components/ui/DirectionTag.vue'
import StockReceiptSlip from '@/components/stock/StockReceiptSlip.vue'
import { stockHistoryApi } from '@/lib/stockHistoryApi'
import { stockApi, type StockHideSelection } from '@/lib/stockApi'
import { STOCK_IN_TAG, stockRowKey } from '@/lib/stockSource'
import { ApiError } from '@/lib/api'
import { nowTimestamp } from '@/lib/date'
import { useStockReceiptPrint } from '@/lib/stockReceiptPrint'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { Item, StockHistoryRow, StockHistoryTotals, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| Transaction History panel — GET /stock-details/history
|--------------------------------------------------------------------------
| Legacy "Stock Details" screen's top-right paginated history table, scoped
| to the picked user (or the logged-in head when none is picked): Type/Item/
| date-range filters, a grand-totals row (across the full filtered set, not
| just the current page — the backend computes this before paginating), then
| the row-level list.
|
| Printing. Both buttons used to be a bare window.print(), which printed the
| entire page — sidebar, other panels, everything — because there was no
| isolation at all. Fixed the same way HeadStockSummaryPanel's slip is: a
| print-only root, toggled by a body class so an @media print rule can hide
| `body *` and re-show just that root, with `afterprint` clearing the class
| again. Two separate roots/classes because this panel has two different
| print targets: the row button prints one transaction as a receipt, the
| header button prints the current page of the table as a report — treating
| them as the same target would flash the wrong content for whichever button
| gets clicked second.
|
| The row receipt is the legacy "X TO Y" slip (StockReceiptSlip), fetched
| when the button is pressed by useStockReceiptPrint(): GET /stock/reports/
| id-wise for the date/time, both party names and item remarks, and
| GET /stock/reports/items-obcb for the OB/CB lines — /stock-details/history
| carries neither a timestamp nor balances. Pcs is the one figure only this
| table has, so it is passed along from the row. The page report still
| prints straight from the rows already on screen.
|
| The `users` prop (the list StockManagementView already loads for
| UserPickerPanel) resolves the viewed-as name: the report caption and the
| receipt's "<name> Bal" lines.
|
| Hide (POST /stock/hide) lives here because this is the only screen that
| lists stock_ids. It is NOT a delete: the rows stay in the ledger and keep
| affecting balances, they just stop being listed by getHistory and
| getAvailableMetals, both of which filter is_hided. hideStocks also hides
| the PARENT lot of any row that has a stock_in_id, so hiding one child can
| take a whole lot out of the metal picker; the operator is told before
| confirming.
|
| Show hidden (2026-12-10) lists only the hidden rows (hidden=1), where the
| selection offers Unhide (POST /stock/unhide) instead, no confirmation: it
| only puts rows back.
|
| Rows come from both stock tables (2026-12-10): Stock In / GMS In / Numeric
| Wastage In entries are `source: 'stock_in'`, numbered separately, so rows
| and the selection are keyed by stockRowKey(source, id), and Hide / Unhide
| send those ids as stock_in_ids.
|--------------------------------------------------------------------------
*/

const props = withDefaults(
  defineProps<{
    items: Item[]
    employeeId?: number | null
    users?: UserDetailListItem[]
    reloadItems?: () => unknown
    /** The page is reloading (spins the Refresh icon). */
    refreshing?: boolean
  }>(),
  { employeeId: null, users: () => [], refreshing: false },
)
const emit = defineEmits<{ refresh: [] }>()

const auth = useAuthStore()
const toast = useToastStore()

const PER_PAGE = 10

const typeFilter = ref<'IN' | 'OUT' | null>(null)
const itemFilter = ref<number | null>(null)
const fromDate = ref('')
const toDate = ref('')
const page = ref(1)
const showHidden = ref(false)

const rows = ref<StockHistoryRow[]>([])
const totals = ref<StockHistoryTotals>({ grams: 0, purity: 0, pcs: 0 })
const lastPage = ref(1)
const total = ref(0)
const isLoading = ref(false)
const loadError = ref('')

const typeOptions = [
  { value: 'OUT' as const, label: 'Out' },
  { value: 'IN' as const, label: 'In' },
]

const itemOptions = computed(() =>
  props.items.map((item) => ({ value: item.item_id, label: item.item_name })),
)

const hasFilters = computed(
  () => typeFilter.value !== null || itemFilter.value !== null || fromDate.value !== '' || toDate.value !== '',
)

function formatNumber(value: number) {
  return Number.isFinite(value) ? value.toLocaleString(undefined, { maximumFractionDigits: 3 }) : '0'
}

// Load More (legacy, 2026-12-24): each press appends the next 10.
const hasMore = computed(() => page.value < lastPage.value)

async function load(append = false) {
  if (!auth.user) return
  if (!append) page.value = 1
  isLoading.value = true
  loadError.value = ''
  // A selection only ever refers to rows on screen. A fresh load drops it,
  // so a filter change can't carry hidden-away ids into the next Hide;
  // Load More keeps it (the rows stay).
  if (!append) selectedIds.value = new Set()
  try {
    const result = await stockHistoryApi.list({
      // Scope the list to the picked user when one is selected, else the
      // logged-in head. Each row's In/Out label and counterparty come from the
      // logged-in user's side (since 2026-11-13: a head's Stock Out shows as
      // Out, not as the picked user's In). Rows they aren't a party to fall
      // back to the picked user's side. The Type filter uses the same rule.
      head_id: props.employeeId ?? auth.user.user_id,
      employee_id: props.employeeId ?? undefined,
      type: typeFilter.value ?? undefined,
      item_id: itemFilter.value ?? undefined,
      from_date: fromDate.value || undefined,
      to_date: toDate.value || undefined,
      page_size: PER_PAGE,
      page: page.value,
      hidden: showHidden.value || undefined,
    })
    rows.value = append ? [...rows.value, ...result.transactions.data] : result.transactions.data
    lastPage.value = result.transactions.last_page
    total.value = result.transactions.total
    totals.value = result.totals
  } catch (err) {
    if (append) page.value -= 1
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load transaction history.'
  } finally {
    isLoading.value = false
  }
}

onMounted(() => load())
watch([typeFilter, itemFilter, fromDate, toDate, showHidden, () => props.employeeId], () => load())

function loadMore() {
  if (isLoading.value || !hasMore.value) return
  page.value += 1
  load(true)
}
/*
| Hide / Unhide selection. Keyed by stockRowKey(source, id) rather than row
| index so it survives a re-sort, and cleared on every load so a selection
| can never outlive the page it was made on.
*/
const selectedIds = ref<Set<string>>(new Set())
const isHiding = ref(false)
const confirmingHide = ref(false)

const selectedCount = computed(() => selectedIds.value.size)
const allOnPageSelected = computed(
  () => rows.value.length > 0 && rows.value.every((row) => selectedIds.value.has(rowKey(row))),
)

function rowKey(row: StockHistoryRow): string {
  return stockRowKey(row.source, row.id)
}

/** The selected rows on this page, split by table for the API. */
function selection(): StockHideSelection {
  const picked = rows.value.filter((row) => selectedIds.value.has(rowKey(row)))
  return {
    stock: picked.filter((row) => row.source !== 'stock_in').map((row) => row.id),
    stock_in: picked.filter((row) => row.source === 'stock_in').map((row) => row.id),
  }
}

function toggleRow(id: string) {
  // Reassigned rather than mutated — a Set mutation is not reactive.
  const next = new Set(selectedIds.value)
  if (next.has(id)) next.delete(id)
  else next.add(id)
  selectedIds.value = next
}

function toggleAllOnPage() {
  const next = new Set(selectedIds.value)
  if (allOnPageSelected.value) rows.value.forEach((row) => next.delete(rowKey(row)))
  else rows.value.forEach((row) => next.add(rowKey(row)))
  selectedIds.value = next
}

async function confirmHide() {
  if (isHiding.value || selectedIds.value.size === 0) return
  isHiding.value = true
  try {
    await stockApi.postHideStocks(selection())
    toast.show(`Hid ${selectedIds.value.size} transaction(s).`, 'success')
    confirmingHide.value = false
    selectedIds.value = new Set()
    await load()
  } catch (err) {
    toast.show(
      err instanceof ApiError ? err.message : 'Failed to hide the selected transactions.',
      'error',
    )
  } finally {
    isHiding.value = false
  }
}

async function unhideSelected() {
  if (isHiding.value || selectedIds.value.size === 0) return
  isHiding.value = true
  try {
    await stockApi.postUnhideStocks(selection())
    toast.show(`Unhid ${selectedIds.value.size} transaction(s).`, 'success')
    selectedIds.value = new Set()
    await load()
  } catch (err) {
    toast.show(
      err instanceof ApiError ? err.message : 'Failed to unhide the selected transactions.',
      'error',
    )
  } finally {
    isHiding.value = false
  }
}

function toggleShowHidden() {
  confirmingHide.value = false
  showHidden.value = !showHidden.value
}

// The one name this panel doesn't otherwise carry: whichever user the
// history is being viewed AS. Falls back to the signed-in operator when no
// one is picked in UserPickerPanel, matching load()'s own `head_id` fallback
// (props.employeeId ?? auth.user.user_id) so the printed name always agrees
// with whose ledger is actually on screen.
const headName = computed(() => {
  if (props.employeeId !== null) {
    const picked = props.users.find((u) => u.id === props.employeeId)
    if (picked) return picked.full_name || picked.name
  }
  return auth.user?.name ?? 'Head'
})

const PRINT_TABLE_CLASS = 'printing-txn-table'

// Stamped on the page report at print time — /stock-details/history returns
// no per-row time to print instead.
const printedAt = ref('')

async function printWithClass(bodyClass: string) {
  printedAt.value = nowTimestamp()
  document.body.classList.add(bodyClass)
  await nextTick()
  // afterprint rather than a synchronous cleanup: window.print() blocks until
  // the dialog closes in Chrome but returns immediately in Safari, where
  // removing the class right after the call would strip the styling
  // mid-print.
  window.addEventListener('afterprint', () => document.body.classList.remove(bodyClass), {
    once: true,
  })
  window.print()
}

// Row-level receipt, printed from the ledger on screen — the same
// picked-user-else-signed-in-head fallback load() uses for head_id.
const { receipt, printingId, printReceipt } = useStockReceiptPrint()

function printRow(row: StockHistoryRow) {
  const viewerId = props.employeeId ?? auth.user?.user_id
  if (viewerId === undefined) return
  printReceipt(row.id, { userId: viewerId, name: headName.value }, row.pcs || null, row.source)
}

// Header button — the current page of the table, not the whole app shell.
function printTable() {
  printWithClass(PRINT_TABLE_CLASS)
}

/* The user's columns (2026-12-08), on screen and on the printed page. */
const tableColumns = useTableColumns('transaction-history', [
  { key: 'select', label: 'Select', pinned: 'start' as const },
  { key: 'sno', label: 'Sno.', pinned: 'start' as const },
  { key: 'id', label: 'ID', locked: true },
  { key: 'item_name', label: 'Item' },
  { key: 'stock_type', label: 'Stock Type' },
  { key: 'grams', label: 'Grams' },
  { key: 'pcs', label: 'Pcs' },
  { key: 'touch', label: 'Touch' },
  { key: 'wastage', label: 'Wastage' },
  { key: 'purity', label: 'Purity' },
  { key: 'user', label: 'User' },
  { key: 'remarks', label: 'Remarks' },
  { key: 'print', label: 'Print', pinned: 'end' as const },
])

const NUMERIC = ['grams', 'pcs', 'touch', 'wastage', 'purity']
const totalCells = computed(() => totalRow(tableColumns.columns, ['grams', 'pcs', 'purity']))
const totalOf = (key: string) => (key === 'grams' || key === 'pcs' || key === 'purity' ? formatNumber(totals.value[key]) : '')

function headerClass(key: string): string {
  const side = NUMERIC.includes(key) ? 'text-right' : key === 'print' ? 'text-center' : 'text-left'
  return `${side} px-[4px]${key === 'select' ? ' w-8' : ''}`
}

// The printed page report has no ID column unless the columns were changed.
const printColumns = computed(() => {
  const all = [
    { col: 'id', label: 'ID', num: false, text: (r: StockHistoryRow) => (r.source === 'stock_in' ? `${r.id} ${STOCK_IN_TAG}` : String(r.id)) },
    { col: 'item_name', label: 'Item', num: false, text: (r: StockHistoryRow) => r.item_name || '—' },
    { col: 'stock_type', label: 'Type', num: false, text: (r: StockHistoryRow) => (r.stock_type === 'IN' ? 'In' : 'Out') },
    { col: 'grams', label: 'Grams', num: true, text: (r: StockHistoryRow) => formatNumber(r.grams) },
    { col: 'pcs', label: 'Pcs', num: true, text: (r: StockHistoryRow) => (r.pcs ? formatNumber(r.pcs) : '') },
    { col: 'touch', label: 'Touch', num: true, text: (r: StockHistoryRow) => formatNumber(r.touch) },
    { col: 'wastage', label: 'Wastage', num: true, text: (r: StockHistoryRow) => formatNumber(r.wastage) },
    { col: 'purity', label: 'Purity', num: true, text: (r: StockHistoryRow) => formatNumber(r.purity) },
    { col: 'user', label: 'Party', num: false, text: (r: StockHistoryRow) => r.user || '—' },
    { col: 'remarks', label: 'Remarks', num: false, text: (r: StockHistoryRow) => r.remarks || '—' },
  ]
  return tableColumns.customKeys ? arrangeFields(all, tableColumns.customKeys) : all.slice(1)
})
const printTotalCells = computed(() =>
  totalRow(
    printColumns.value.map((c) => ({ key: c.col, label: c.label })),
    ['grams', 'pcs', 'purity'],
  ),
)

defineExpose({ refresh: () => load() })
</script>

<template>
  <!--
    The legacy layout (2026-12-24, 1366 × 768): "Transaction History :" in
    bold, our extras as small icons at the end of that line (Columns, Show
    hidden, Print, Refresh), the four filters at the legacy widths, then a
    160px box that scrolls: Total above and below the rows, and a Load More
    button under them (10 at a time, appended) in place of the pager.
  -->
  <div class="w-full">
    <div class="flex h-[20px] items-center gap-[6px]">
      <h2 class="text-[14px] font-bold text-slate-900" :title="`Whose ledger: ${headName}`">Transaction History :</h2>
      <span v-if="showHidden" class="rounded-[3px] bg-slate-200 px-1.5 text-[11px] text-slate-700">Hidden only</span>
      <div class="ml-auto flex items-center gap-[4px]">
        <button
          v-if="selectedCount > 0 && !showHidden"
          type="button"
          class="flex h-[22px] items-center gap-1 rounded-[3px] px-[6px] text-[12px] font-medium text-outflow-700 hover:bg-outflow-50"
          @click="confirmingHide = true"
        >
          <EyeOff class="h-3 w-3" /> Hide {{ selectedCount }}
        </button>
        <button
          v-if="selectedCount > 0 && showHidden"
          type="button"
          class="flex h-[22px] items-center gap-1 rounded-[3px] px-[6px] text-[12px] font-medium text-emerald-700 hover:bg-emerald-50 disabled:opacity-40"
          :disabled="isHiding"
          @click="unhideSelected"
        >
          <Eye class="h-3 w-3" /> {{ isHiding ? 'Unhiding…' : `Unhide ${selectedCount}` }}
        </button>
        <ColumnPicker :table="tableColumns" icon-only />
        <button
          type="button"
          class="flex h-[22px] w-[24px] items-center justify-center rounded-[3px] hover:bg-slate-100"
          :class="showHidden ? 'bg-slate-200 text-ink-900' : 'text-slate-500'"
          :aria-pressed="showHidden"
          aria-label="Show hidden"
          title="Show hidden: list only the hidden transactions, to unhide them"
          @click="toggleShowHidden"
        >
          <component :is="showHidden ? Eye : EyeOff" class="h-3.5 w-3.5" />
        </button>
        <button
          type="button"
          class="flex h-[22px] w-[24px] items-center justify-center rounded-[3px] text-slate-500 hover:bg-slate-100 hover:text-ink-900 disabled:cursor-not-allowed disabled:opacity-40"
          aria-label="Print transaction history"
          title="Print the loaded rows of the history"
          :disabled="rows.length === 0"
          @click="printTable"
        >
          <Printer class="h-3.5 w-3.5" />
        </button>
        <button
          type="button"
          class="flex h-[22px] w-[24px] items-center justify-center rounded-[3px] text-slate-500 hover:bg-slate-100 hover:text-ink-900 disabled:cursor-not-allowed"
          aria-label="Refresh"
          title="Refresh the page's lists and this history"
          :disabled="refreshing"
          @click="emit('refresh')"
        >
          <RefreshCw class="h-3.5 w-3.5" :class="refreshing ? 'animate-spin' : ''" />
        </button>
      </div>
    </div>

    <div
      v-if="confirmingHide"
      class="mt-1 border border-outflow-100 bg-outflow-50 px-3 py-2 text-xs text-outflow-700"
      role="alertdialog"
      aria-labelledby="hide-confirm-title"
    >
      <p id="hide-confirm-title" class="font-semibold">Hide {{ selectedCount }} transaction(s)?</p>
      <p class="mt-1 text-slate-700">
        They stay in the ledger and keep affecting balances — they just stop appearing in this
        history and in the metal picker. Any selected row drawn from a parent lot hides that lot
        too. <strong class="text-outflow-700">Show hidden</strong> lists them again, to unhide.
      </p>
      <div class="mt-2 flex items-center gap-2">
        <BaseButton variant="secondary" size="xs-tall" :disabled="isHiding" @click="confirmingHide = false">
          Cancel
        </BaseButton>
        <BaseButton variant="outflow" size="xs-tall" :disabled="isHiding" @click="confirmHide">
          {{ isHiding ? 'Hiding…' : 'Hide them' }}
        </BaseButton>
      </div>
    </div>

    <!-- The legacy widths 92 / 153 / 152 / 214, 30 apart, as shares of the line (exact at 701px); two per line on a phone. -->
    <div class="mt-[3px] grid grid-cols-2 gap-2 sm:grid-cols-[92fr_153fr_152fr_214fr] sm:gap-x-[30px] sm:gap-y-0">
      <div class="legacy-h34 min-w-0">
        <BaseSelect v-model="typeFilter" :options="typeOptions" placeholder="Type" aria-label="Type" />
      </div>
      <div class="legacy-h34 min-w-0">
        <BaseSelect v-model="itemFilter" :options="itemOptions" :reload="reloadItems" placeholder="Item" aria-label="Item" />
      </div>
      <div class="legacy-h34 min-w-0">
        <BaseInput v-model="fromDate" type="date" aria-label="From date" title="From date" clearable />
      </div>
      <div class="legacy-h34 min-w-0">
        <BaseInput v-model="toDate" type="date" aria-label="To date" title="To date" clearable />
      </div>
    </div>

    <p v-if="loadError" class="mt-2 text-sm text-red-700">{{ loadError }}</p>

    <div
      v-else
      class="relative mt-[8px] h-[160px] overflow-auto border border-slate-200 bg-white"
      :class="isLoading && rows.length > 0 ? 'opacity-60' : ''"
    >
      <div v-if="isLoading && rows.length === 0" class="py-6 text-center text-sm text-slate-500">
        Loading transactions…
      </div>
      <table v-else class="legacy-bordered min-w-full text-[13px] leading-[18px]">
        <thead class="sticky top-0 z-10 bg-white">
          <tr class="bg-gold-50 font-semibold text-ink-900">
            <td
              v-for="cell in totalCells"
              :key="cell.key"
              :colspan="cell.span"
              class="px-[4px] py-[3px]"
              :class="totalOf(cell.key) ? 'text-right font-figure tabular-nums' : ''"
            >
              <span v-if="cell.label">Total</span>
              {{ totalOf(cell.key) }}
            </td>
          </tr>
          <tr class="border-b border-slate-300 whitespace-nowrap text-slate-900">
            <th
              v-for="column in tableColumns.columns"
              :key="column.key"
              scope="col"
              class="py-[3px] font-semibold"
              :class="headerClass(column.key)"
            >
              <input
                v-if="column.key === 'select'"
                type="checkbox"
                class="h-3.5 w-3.5 rounded border-slate-300 accent-ink-900"
                aria-label="Select all loaded rows"
                :checked="allOnPageSelected"
                :disabled="rows.length === 0"
                @change="toggleAllOnPage"
              />
              <template v-else>{{ column.label }}</template>
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-if="rows.length === 0">
            <td :colspan="tableColumns.columns.length" class="px-4 py-6 text-center text-slate-500">
              {{
                showHidden
                  ? 'No hidden transactions.'
                  : hasFilters
                    ? 'No transactions match these filters.'
                    : 'No transactions recorded yet.'
              }}
            </td>
          </tr>
          <tr
            v-for="(row, index) in rows"
            :key="rowKey(row)"
            :class="selectedIds.has(rowKey(row)) ? 'bg-gold-50' : 'hover:bg-slate-50'"
          >
            <template v-for="column in tableColumns.columns" :key="column.key">
              <td v-if="column.key === 'select'" class="px-[4px] py-[3px]">
                <input
                  type="checkbox"
                  class="h-3.5 w-3.5 rounded border-slate-300 accent-ink-900"
                  :aria-label="`Select transaction ${row.id}`"
                  :checked="selectedIds.has(rowKey(row))"
                  @change="toggleRow(rowKey(row))"
                />
              </td>
              <td v-else-if="column.key === 'sno'" class="px-[4px] py-[3px] font-figure tabular-nums text-slate-500">
                {{ index + 1 }}
              </td>
              <td v-else-if="column.key === 'id'" class="px-[4px] py-[3px] whitespace-nowrap font-figure tabular-nums text-slate-700">
                {{ row.id }}
                <span v-if="row.source === 'stock_in'" class="font-sans text-[11px] text-slate-400" title="A Stock In / GMS In / Numeric Wastage In entry (its own numbering)">{{ STOCK_IN_TAG }}</span>
              </td>
              <td v-else-if="column.key === 'item_name'" class="px-[4px] py-[3px] text-slate-800">
                {{ row.item_name || '—' }}
              </td>
              <td v-else-if="column.key === 'stock_type'" class="px-[4px] py-[3px]">
                <DirectionTag :direction="row.stock_type === 'IN' ? 'in' : 'out'" variant="pill" />
              </td>
              <td v-else-if="column.key === 'grams'" class="px-[4px] py-[3px] text-right font-figure tabular-nums text-slate-900">
                {{ formatNumber(row.grams) }}
              </td>
              <td v-else-if="column.key === 'pcs'" class="px-[4px] py-[3px] text-right font-figure tabular-nums text-slate-600">
                {{ formatNumber(row.pcs) }}
              </td>
              <td v-else-if="column.key === 'touch'" class="px-[4px] py-[3px] text-right font-figure tabular-nums text-slate-600">
                {{ formatNumber(row.touch) }}
              </td>
              <td v-else-if="column.key === 'wastage'" class="px-[4px] py-[3px] text-right font-figure tabular-nums text-slate-600">
                {{ formatNumber(row.wastage) }}
              </td>
              <td v-else-if="column.key === 'purity'" class="px-[4px] py-[3px] text-right font-figure tabular-nums text-slate-900">
                {{ formatNumber(row.purity) }}
              </td>
              <td v-else-if="column.key === 'user'" class="px-[4px] py-[3px] whitespace-nowrap text-slate-700">{{ row.user || '—' }}</td>
              <td
                v-else-if="column.key === 'remarks'"
                class="max-w-[12rem] truncate px-[4px] py-[3px] text-slate-600"
                :title="row.remarks || undefined"
              >
                {{ row.remarks || '—' }}
              </td>
              <td v-else-if="column.key === 'print'" class="px-[4px] py-[3px] text-center">
                <button
                  type="button"
                  class="inline-flex h-[22px] w-[23px] items-center justify-center rounded-[3px] bg-outflow-600 text-white hover:bg-outflow-700 disabled:cursor-not-allowed disabled:opacity-40"
                  :aria-label="`Print transaction ${row.id}`"
                  :disabled="printingId !== null"
                  @click="printRow(row)"
                >
                  <Printer class="h-3 w-3" :class="printingId === rowKey(row) ? 'animate-pulse' : ''" />
                </button>
              </td>
            </template>
          </tr>
        </tbody>
        <tfoot v-if="rows.length > 0">
          <tr class="border-t border-slate-300 bg-gold-50 font-semibold text-ink-900">
            <td
              v-for="cell in totalCells"
              :key="cell.key"
              :colspan="cell.span"
              class="px-[4px] py-[3px]"
              :class="totalOf(cell.key) ? 'text-right font-figure tabular-nums' : ''"
            >
              <span v-if="cell.label">Total</span>
              {{ totalOf(cell.key) }}
            </td>
          </tr>
        </tfoot>
      </table>
      <div v-if="hasMore" class="px-[6px] py-[6px]">
        <BaseButton variant="outflow" size="legacy" class="w-[93px]" :disabled="isLoading" @click="loadMore">
          Load More
        </BaseButton>
      </div>
    </div>
  </div>

  <StockReceiptSlip v-if="receipt" :receipt="receipt" />

  <!--
    Print-only report for the current page of the table. Same isolation
    pattern as the row receipt (StockReceiptSlip) but a different body class,
    so the two can never both be visible for the same print.
  -->
  <div class="txn-print-root txn-print-table hidden">
    <table>
      <caption>
        Transaction History — {{ headName }}
        <span class="tp-stamp">Printed {{ printedAt }}</span>
      </caption>
      <thead>
        <tr>
          <th v-for="column in printColumns" :key="column.col">{{ column.label }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="rowKey(row)">
          <td v-for="column in printColumns" :key="column.col" :class="{ 'tp-num': column.num }">{{ column.text(row) }}</td>
        </tr>
      </tbody>
      <tfoot>
        <tr>
          <td v-for="cell in printTotalCells" :key="cell.key" :colspan="cell.span" :class="{ 'tp-num': totalOf(cell.key) }">
            <template v-if="cell.label">Total </template>{{ totalOf(cell.key) }}
          </td>
        </tr>
      </tfoot>
    </table>
  </div>
</template>

<!--
  Not scoped: the @media print rule has to reach `body *` to hide the rest
  of the app, which a scoped style cannot do. Everything else is namespaced
  under .txn-print-root so nothing leaks onto the normal page.
-->
<style>
.txn-print-root table {
  border-collapse: collapse;
  color: #000;
  font-size: 11px;
}

.txn-print-root th,
.txn-print-root td {
  border: 1px solid #000;
  padding: 2px 6px;
}

.txn-print-root .tp-stamp {
  text-align: center;
  font-weight: 700;
}

.txn-print-root .tp-num {
  text-align: right;
  font-variant-numeric: tabular-nums;
}

.txn-print-root.txn-print-table caption {
  caption-side: top;
  margin-bottom: 6px;
  text-align: left;
  font-weight: 700;
}

.txn-print-root.txn-print-table .tp-stamp {
  display: block;
  font-weight: 400;
  font-size: 10px;
}

@media print {
  body.printing-txn-table * {
    visibility: hidden;
  }

  body.printing-txn-table .txn-print-root.txn-print-table,
  body.printing-txn-table .txn-print-root.txn-print-table * {
    visibility: visible;
  }

  /* Beats Tailwind's `.hidden` on specificity, so the report only ever
     appears for its own print and never on screen. */
  body.printing-txn-table .txn-print-root.txn-print-table {
    display: block;
    position: fixed;
    inset: 0;
    margin: 0;
    padding: 0;
  }
}
</style>
