<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Eye, Printer } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import DataTable from '@/components/ui/DataTable.vue'
import { useTableColumns } from '@/lib/useTableColumns'
import ThermalPrintModal from './ThermalPrintModal.vue'
import CashTxnDetailModal from './CashTxnDetailModal.vue'
import GoldCorrectionHost from './GoldCorrectionHost.vue'
import { cashTxnDetailsApi } from '@/lib/cashTxnDetailsApi'
import { ApiError } from '@/lib/api'
import { formatDateOnly, formatDateTime } from '@/lib/date'
import { cashRowTint, cashTotalText, type TickedEntry } from '@/lib/cashManagement'
import { CASH_HISTORY_COLUMNS } from '@/lib/cashHistoryPrint'
import { cashMethodLabel, cashTypeBadge } from '@/lib/cashTxnTypes'
import NumericWastageCorrectionModal from '@/components/stock/NumericWastageCorrectionModal.vue'
import type {
  CashTxnHistoryRow,
  CashTxnHistoryType,
  GoldCorrectionRequest,
  NumericWastageCorrectionRequest,
} from '@/types'
import type { DataTableColumn } from '@/types/table'

/*
|--------------------------------------------------------------------------
| Cash Txn History table — GET /cash-txn-details/in-history|out-history
|--------------------------------------------------------------------------
| `userId` is optional as of PR #46 (2026-09-22, backend commit 60b3816):
| the backend now scopes by `head_id` alone (Out = sender is the head,
| In = recipient is the head) when `cash_user_id` is omitted, matching the
| legacy screen's "pick a Head, see everything" behaviour. Passing a
| `userId` narrows to that one counterparty, same as before
| (PENDING_WORK.md #36, fixed). `refreshKey` is a plain prop the parent
| bumps after a save so the just-recorded entry shows up without a manual
| reload.
|
| Legacy layout (2026-12-26): the legacy columns (ID with the receipt,
| Given To, Given By, Category, Source, Cash, Type, Remarks, Remainders,
| Added At, Hidden), the whole total above and below, Load More (10 more
| each press) instead of pages, EXPENSE rows pink and INCOME blue. The
| Hidden tick boxes (v-model:selected) feed the page's Hide pair.
|--------------------------------------------------------------------------
*/

const props = defineProps<{
  direction: 'in' | 'out'
  headId: number
  userId: number | null
  fromDate?: string
  toDate?: string
  refreshKey?: number
}>()
/** The ticked Hidden boxes (id and amount); the page pairs one In with one Out. */
const selected = defineModel<TickedEntry[]>('selected', { default: () => [] })

const PER_PAGE = 10

const rows = ref<CashTxnHistoryRow[]>([])
const page = ref(1)
const lastPage = ref(1)
const total = ref(0)
const totalAmount = ref<string | null>(null)
const isLoading = ref(true)
const isLoadingMore = ref(false)
const loadError = ref('')

// Shared with the Print (lib/cashHistoryPrint.ts), table key 'cash-history'.
const columns: DataTableColumn<CashTxnHistoryRow>[] = CASH_HISTORY_COLUMNS
const tableColumns = useTableColumns('cash-history', columns)
const hasMore = computed(() => page.value < lastPage.value)
const totalText = computed(() => cashTotalText(totalAmount.value ?? 0))

function isTicked(txnId: number) {
  return selected.value.some((e) => e.txn_id === txnId)
}
function toggleSelected(row: CashTxnHistoryRow, on: boolean) {
  const rest = selected.value.filter((e) => e.txn_id !== row.txn_id)
  selected.value = on ? [...rest, { txn_id: row.txn_id, amount: row.amount }] : rest
}

const printTxnId = ref<number | null>(null)
const detailTxnId = ref<number | null>(null)
// Set while a gold entry is being corrected from a row's detail modal
// (BACKEND_TODO §17 phase 3); the detail modal closes first, so the two
// modals never stack.
const goldCorrection = ref<GoldCorrectionRequest | null>(null)

function startGoldCorrection(request: GoldCorrectionRequest) {
  detailTxnId.value = null
  goldCorrection.value = request
}

function finishGoldCorrection() {
  goldCorrection.value = null
  load()
}

// Same for a numeric wastage line's cash entry (§17).
const numericWastageCorrection = ref<NumericWastageCorrectionRequest | null>(null)

function startNumericWastageCorrection(request: NumericWastageCorrectionRequest) {
  detailTxnId.value = null
  numericWastageCorrection.value = request
}

function finishNumericWastageCorrection() {
  numericWastageCorrection.value = null
  load()
}

// Shared with One Day Action's cash section (lib/cashTxnTypes.ts).
function typeBadge(type: CashTxnHistoryType) {
  return cashTypeBadge(type)
}

function methodLabel(row: CashTxnHistoryRow) {
  return cashMethodLabel(row.payment_method, row.bank?.bank_name, row.amnt_transfer_from_head)
}

// First page (`more` false) replaces the rows; Load More appends the next.
async function load(more = false) {
  if (more) isLoadingMore.value = true
  else {
    isLoading.value = true
    page.value = 1
  }
  loadError.value = ''
  try {
    const query = {
      head_id: props.headId,
      cash_user_id: props.userId ?? undefined,
      from_date: props.fromDate || undefined,
      to_date: props.toDate || undefined,
      per_page: PER_PAGE,
      page: page.value,
    }
    const result =
      props.direction === 'in'
        ? await cashTxnDetailsApi.getInHistory(query)
        : await cashTxnDetailsApi.getOutHistory(query)
    rows.value = more ? [...rows.value, ...result.data] : result.data
    lastPage.value = result.meta.last_page
    total.value = result.meta.total
    totalAmount.value = result.meta.total_amount ?? null
    // A ticked entry no longer listed (hidden, or another head) is unticked.
    if (!more) selected.value = selected.value.filter((e) => result.data.some((r) => r.txn_id === e.txn_id))
  } catch (err) {
    if (more) page.value -= 1
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load history.'
  } finally {
    isLoading.value = false
    isLoadingMore.value = false
  }
}

function loadMore() {
  if (!hasMore.value || isLoadingMore.value) return
  page.value += 1
  void load(true)
}

onMounted(() => load())

watch(
  () => [props.headId, props.userId, props.fromDate, props.toDate, props.refreshKey],
  () => load(),
)
</script>

<template>
  <div>
    <p
      v-if="loadError"
      class="mb-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
    >
      {{ loadError }}
    </p>

    <div v-if="isLoading" class="rounded-lg border border-slate-200 bg-white px-4 py-8 text-center text-sm text-slate-500">
      Loading…
    </div>

    <template v-else>
      <!-- The whole total, above the table and again below it (legacy). -->
      <div class="mb-1 flex items-center justify-between gap-2">
        <p
          class="flex-1 rounded-md bg-amber-50 px-3 py-1.5 text-center font-figure text-[15px] font-semibold tabular-nums text-ink-900"
          :data-testid="`cash-${direction}-total`"
        >
          {{ totalText }}
        </p>
        <ColumnPicker :table="tableColumns" icon-only />
      </div>
      <!-- size="sm": these always render two-up on Cash Management. -->
      <DataTable
        :columns="tableColumns.columns"
        :rows="rows"
        size="sm"
        :row-class="(row) => cashRowTint(row.type)"
        empty-message="No entries recorded yet."
      >
        <template #added_at="{ value }">
          <span class="font-figure whitespace-nowrap tabular-nums">{{ formatDateTime(value as string | null) }}</span>
        </template>
        <template #given_to="{ row }">{{ row.given_to_user?.name ?? '—' }}</template>
        <template #given_by="{ row }">{{ row.given_by_user?.name ?? '—' }}</template>
        <template #type="{ value }">
          <span
            class="inline-flex rounded px-1.5 py-0.5 font-figure text-[11px] leading-4 font-semibold tracking-[0.06em] whitespace-nowrap uppercase"
            :class="typeBadge(value as CashTxnHistoryType).class"
          >
            {{ typeBadge(value as CashTxnHistoryType).label }}
          </span>
        </template>
        <template #category="{ row }">{{ row.category?.category_name ?? '—' }}</template>
        <template #amount="{ value }">
          <span class="font-figure text-[15px] font-semibold tabular-nums text-ink-900">
            {{ Number(value).toLocaleString('en-IN') }}
          </span>
        </template>
        <template #payment_method="{ row }">
          <span class="whitespace-nowrap">{{ methodLabel(row) }}</span>
        </template>
        <template #remarks="{ value }"><span class="block max-w-[18rem] truncate print:max-w-none print:whitespace-normal" :title="(value as string) || undefined">{{ value || '—' }}</span></template>
        <template #remainder="{ row }">
          <span
            v-if="row.remainder || row.remainder_at"
            class="block max-w-[14rem] truncate"
            :title="[row.remainder, row.remainder_at ? formatDateOnly(row.remainder_at) : ''].filter(Boolean).join(' · ')"
          >
            {{ row.remainder || '' }}<span v-if="row.remainder_at" class="ml-1 font-figure text-slate-500 tabular-nums">{{ formatDateOnly(row.remainder_at) }}</span>
          </span>
          <span v-else class="text-slate-400">—</span>
        </template>
        <template #hidden="{ row }">
          <input
            type="checkbox"
            class="h-3.5 w-3.5 accent-ink-900"
            :aria-label="`Tick ${direction === 'in' ? 'In' : 'Out'} entry ${row.txn_id} to hide`"
            :checked="isTicked(row.txn_id)"
            :data-hide-box="row.txn_id"
            @change="toggleSelected(row, ($event.target as HTMLInputElement).checked)"
          />
        </template>
        <template #txn_id="{ value }">
          <div class="flex items-center gap-1">
            <span class="font-figure tabular-nums text-slate-500">{{ value }}</span>
            <div class="flex items-center gap-0.5">
              <button
                type="button"
                class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-ink-900"
                aria-label="View transaction detail"
                title="View transaction detail"
                @click="detailTxnId = value as number"
              >
                <Eye class="h-4 w-4" />
              </button>
              <button
                type="button"
                class="rounded-md p-1.5 text-slate-400 hover:bg-slate-100 hover:text-ink-900"
                aria-label="Print receipt"
                title="Print receipt"
                @click="printTxnId = value as number"
              >
                <Printer class="h-4 w-4" />
              </button>
            </div>
          </div>
        </template>
      </DataTable>
      <p
        v-if="rows.length > 0"
        class="mt-1 rounded-md bg-amber-50 px-3 py-1.5 text-center font-figure text-[15px] font-semibold tabular-nums text-ink-900"
      >
        {{ totalText }}
      </p>

      <div class="mt-2 flex items-center justify-between text-xs text-slate-500">
        <span class="font-figure tabular-nums">{{ rows.length }} of {{ total }}</span>
        <BaseButton
          v-if="hasMore"
          size="sm"
          variant="secondary"
          :loading="isLoadingMore"
          :disabled="isLoadingMore"
          @click="loadMore"
        >
          Load More
        </BaseButton>
      </div>

      <ThermalPrintModal
        v-if="printTxnId !== null"
        :txn-id="printTxnId"
        @close="printTxnId = null"
      />

      <CashTxnDetailModal
        v-if="detailTxnId !== null"
        :txn-id="detailTxnId"
        @close="detailTxnId = null"
        @updated="load()"
        @correct-gold="startGoldCorrection"
        @correct-numeric-wastage="startNumericWastageCorrection"
      />

      <GoldCorrectionHost
        v-if="goldCorrection"
        :gold-entry-id="goldCorrection.goldEntryId"
        :kind="goldCorrection.kind"
        :input="goldCorrection.input"
        :head-name="goldCorrection.headName"
        :customer-name="goldCorrection.customerName"
        @close="goldCorrection = null"
        @saved="finishGoldCorrection"
      />

      <NumericWastageCorrectionModal
        v-if="numericWastageCorrection"
        :request="numericWastageCorrection"
        @close="numericWastageCorrection = null"
        @saved="finishNumericWastageCorrection"
      />
    </template>
  </div>
</template>
