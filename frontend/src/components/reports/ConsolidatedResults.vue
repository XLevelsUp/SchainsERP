<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { Printer } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import DataTable from '@/components/ui/DataTable.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import ConsolidatedTotals from '@/components/reports/ConsolidatedTotals.vue'
import StockIdCell from '@/components/stock/StockIdCell.vue'
import { ApiError } from '@/lib/api'
import { figure, numbered, type ConsolidatedFilters, type ConsolidatedListRow } from '@/lib/consolidated'
import { formatDateTime } from '@/lib/date'
import { stockRowKey } from '@/lib/stockSource'
import type { ConsolidatedQuery, ConsolidatedResult, ConsolidatedRow } from '@/types'
import type { DataTableColumn } from '@/types/table'

/*
| One Consolidated result, laid out as the legacy screen (2026-12-22):
| the Out and In tables, then OUT / TOTAL / IN (once, at the bottom). The app
| shows one (the signed-in head); the admin console one per head, titled
| with its name.
|
| One response carries both sides, but each has its own page number: "Load
| More" on one side uses only that side of the answer.
|
| Loads again whenever `runKey` changes (any filter). An answer to filters
| that have since changed is dropped.
*/

const PAGE_SIZE = 50

const props = defineProps<{
  fetch: (query: ConsolidatedQuery) => Promise<ConsolidatedResult>
  query: ConsolidatedFilters
  runKey: number
  /** The shown columns: one setup for every table on the page. */
  columns: DataTableColumn<ConsolidatedListRow>[]
  title?: string
  /** The row whose receipt is being fetched (stockRowKey), or null. */
  printingId?: string | null
}>()

const emit = defineEmits<{ printRow: [row: ConsolidatedRow] }>()

type Side = 'out' | 'in'

const summary = ref<ConsolidatedResult['summary'] | null>(null)
const sides = reactive({
  out: { rows: [] as ConsolidatedRow[], total: 0, page: 1, loadingMore: false },
  in: { rows: [] as ConsolidatedRow[], total: 0, page: 1, loadingMore: false },
})
const isLoading = ref(false)
const loadError = ref('')
let request = 0

const panes = computed(() =>
  ([['out', 'Out'], ['in', 'In']] as const).map(([side, label]) => ({
    side,
    label,
    rows: numbered(sides[side].rows),
    total: sides[side].total,
    hasMore: sides[side].rows.length < sides[side].total,
    loadingMore: sides[side].loadingMore,
  })),
)

function pageQuery(pageOut: number, pageIn: number): ConsolidatedQuery {
  return { ...props.query, page_size: PAGE_SIZE, page_no_out: pageOut, page_no_in: pageIn }
}

async function load() {
  const mine = ++request
  isLoading.value = true
  loadError.value = ''
  try {
    const result = await props.fetch(pageQuery(1, 1))
    if (mine !== request) return
    summary.value = result.summary
    for (const [side, details] of [['out', result.out_details], ['in', result.in_details]] as const) {
      Object.assign(sides[side], { rows: details.records, total: details.total_count, page: 1, loadingMore: false })
    }
  } catch (err) {
    if (mine !== request) return
    // Never leave the previous filters' figures under the new ones.
    summary.value = null
    for (const side of ['out', 'in'] as const) Object.assign(sides[side], { rows: [], total: 0, page: 1, loadingMore: false })
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load the report.'
  } finally {
    if (mine === request) isLoading.value = false
  }
}

async function loadMore(side: Side) {
  const state = sides[side]
  if (state.loadingMore || isLoading.value) return
  const mine = request
  const next = state.page + 1
  state.loadingMore = true
  loadError.value = ''
  try {
    const result = await props.fetch(side === 'out' ? pageQuery(next, 1) : pageQuery(1, next))
    if (mine !== request) return
    const details = side === 'out' ? result.out_details : result.in_details
    Object.assign(state, { rows: [...state.rows, ...details.records], total: details.total_count, page: next })
  } catch (err) {
    if (mine === request) loadError.value = err instanceof ApiError ? err.message : 'Failed to load more entries.'
  } finally {
    if (mine === request) state.loadingMore = false
  }
}

watch(() => props.runKey, load, { immediate: true })
</script>

<template>
  <section :class="title ? 'rounded-lg border border-slate-200 bg-slate-50/50 p-3' : ''" data-testid="consolidated-section">
    <h2 v-if="title" class="mb-2 text-sm font-semibold text-slate-900">{{ title }}</h2>

    <p v-if="loadError" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
      {{ loadError }}
    </p>

    <LoadingOverlay :loading="isLoading && summary !== null">
      <div class="mb-3 grid items-start gap-3 xl:grid-cols-2">
        <section
          v-for="pane in panes"
          :key="pane.side"
          class="flex min-w-0 flex-col overflow-hidden rounded-lg border border-slate-200 bg-white"
          :data-testid="`consolidated-${pane.side}`"
        >
          <header class="flex items-center gap-2 border-b border-slate-200 px-3 py-1.5">
            <h3 class="text-sm font-semibold text-slate-900">{{ pane.label }} :</h3>
            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-xs font-semibold text-slate-700">Total: {{ pane.total }}</span>
          </header>

          <DataTable
            :columns="columns"
            :rows="pane.rows"
            flush
            max-height="30rem"
            :empty-message="isLoading ? 'Loading…' : `No ${pane.label} entries.`"
          >
            <template #print="{ row }">
              <button
                type="button"
                class="cursor-pointer rounded p-1 text-slate-500 hover:bg-slate-100 hover:text-slate-900 disabled:cursor-not-allowed disabled:opacity-50"
                title="Print receipt"
                :aria-label="`Print transaction ${row.stock_id}`"
                :disabled="Boolean(printingId)"
                @click="emit('printRow', row)"
              >
                <Printer class="h-4 w-4" :class="printingId === stockRowKey(row.source, row.stock_id) ? 'animate-pulse' : ''" />
              </button>
            </template>
            <template #stock_id="{ row }">
              <StockIdCell :id="row.stock_id" :source="row.source" />
            </template>
            <template #given_by_name="{ row }">
              <span class="whitespace-nowrap">{{ row.given_by_name ?? '—' }}</span>
            </template>
            <template #item_name="{ row }">
              <span class="block whitespace-nowrap">{{ row.item_name ?? '—' }}</span>
              <span v-if="row.item_remarks" class="block max-w-[14rem] truncate text-xs text-slate-500" :title="row.item_remarks">
                ({{ row.item_remarks }})
              </span>
            </template>
            <template #given_to_name="{ row }">
              <span class="whitespace-nowrap">{{ row.given_to_name ?? '—' }}</span>
            </template>
            <template
              v-for="key in (['no_of_pcs', 'grams', 'touch', 'waste_value', 'purity', 'ob_purity', 'cb_purity'] as const)"
              :key="key"
              #[key]="{ row }"
            >
              <span class="font-figure tabular-nums" :class="key === 'cb_purity' ? 'font-semibold text-slate-900' : ''">
                {{ figure(row[key]) || '—' }}
              </span>
            </template>
            <template #remarks="{ row }">
              <span class="block max-w-[18rem] truncate text-slate-500 print:max-w-none print:whitespace-normal" :title="row.remarks || undefined">{{ row.remarks || '—' }}</span>
            </template>
            <template #added_at="{ row }">
              <span class="whitespace-nowrap">{{ formatDateTime(row.added_at) }}</span>
            </template>
          </DataTable>

          <div v-if="pane.hasMore" class="flex justify-center border-t border-slate-200 px-3 py-2">
            <BaseButton variant="secondary" :loading="pane.loadingMore" @click="loadMore(pane.side)">Load More</BaseButton>
          </div>
        </section>
      </div>

      <ConsolidatedTotals v-if="summary" :out="summary.out" :in="summary.in" />
    </LoadingOverlay>
  </section>
</template>
