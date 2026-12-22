<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseMultiSelect from '@/components/ui/BaseMultiSelect.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import ConsolidatedResults from '@/components/reports/ConsolidatedResults.vue'
import ConsolidatedReportPrint, { type ConsolidatedPrintKind } from '@/components/reports/ConsolidatedReportPrint.vue'
import StockReceiptSlip from '@/components/stock/StockReceiptSlip.vue'
import { api, ApiError } from '@/lib/api'
import { useCompanyName } from '@/lib/companyName'
import {
  CONSOLIDATED_COLUMNS,
  CONSOLIDATED_TABLE_KEY,
  consolidatedCsv,
  consolidatedUserLabel,
  fetchAllConsolidated,
  type ConsolidatedFilters,
  type ConsolidatedSectionData,
} from '@/lib/consolidated'
import { nowTimestamp, todayDateInputValue } from '@/lib/date'
import { useCompactPage } from '@/lib/density'
import { keepIfOffered } from '@/lib/headUsers'
import { itemsApi } from '@/lib/itemsApi'
import { downloadCsv } from '@/lib/rolesHistory'
import type { ConsolidatedSource, ReportHead } from '@/lib/reportSources'
import { useStockReceiptPrint } from '@/lib/stockReceiptPrint'
import { stockReportsApi } from '@/lib/stockReportsApi'
import { useHeadAssignedUsers } from '@/lib/useHeadAssignedUsers'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { useTableColumns } from '@/lib/useTableColumns'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { ConsolidatedRow, Item, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| Consolidated Reports — the legacy screen, field for field (2026-12-22)
|--------------------------------------------------------------------------
| Users, Items (several), From Date, To Date; then Nihaa Customer Report,
| Print, Customer Report and Export (lib/consolidated.ts). There is no
| Search button: the tables follow the filters. Nothing loads until a user
| or an item is chosen; the dates (and the console's Head) only narrow it.
|
|  - App: the head is the signed-in user.
|  - Admin console: `heads` is passed; one section per head, plus a Head
|    filter. The four buttons cover every head shown. No row receipts (they
|    print from the signed-in user's own ledger).
|--------------------------------------------------------------------------
*/

const props = defineProps<{
  source?: ConsolidatedSource
  heads?: ReportHead[]
}>()

const source = computed<ConsolidatedSource>(
  () =>
    props.source ?? {
      fetch: stockReportsApi.getConsolidated,
      loadUsers: () => userDetailsApi.list(undefined, 'stock'),
      loadItems: () => itemsApi.list(),
    },
)
const grouped = computed(() => props.heads !== undefined)
const companyName = useCompanyName(props.source?.companyApi ?? api)
const toast = useToastStore()
const auth = useAuthStore()

const filters = reactive({
  head_id: null as number | null,
  user_id: null as number | null,
  item_ids: [] as number[],
  from_date: '',
  to_date: '',
})

const users = ref<UserDetailListItem[]>([])
const items = ref<Item[]>([])

// The console's Head filter (2026-12-11): once a head is picked, Users
// offers only that head and its assigned users; a pick no longer offered is
// cleared.
const { choices: userChoices, refresh: refreshUserChoices } = useHeadAssignedUsers({
  allUsers: users,
  headId: () => (source.value.loadUsersOfHead ? filters.head_id : null),
  loadAssigned: (headId) => source.value.loadUsersOfHead?.(headId) ?? Promise.resolve(users.value),
  includeHead: true,
})
watch(userChoices, (list) => {
  filters.user_id = keepIfOffered(filters.user_id, list)
})

const userOptions = computed(() => userChoices.value.map((u) => ({ value: u.id, label: consolidatedUserLabel(u) })))
const itemOptions = computed(() => items.value.map((i) => ({ value: i.item_id, label: i.item_name })))
const headOptions = computed(() => (props.heads ?? []).map((h) => ({ value: h.id, label: h.name })))
const pickedUser = computed(() => users.value.find((u) => u.id === filters.user_id) ?? null)

const query = computed<ConsolidatedFilters>(() => ({
  user_id: filters.user_id ?? undefined,
  item_id: filters.item_ids.length ? [...filters.item_ids] : undefined,
  from_date: filters.from_date || undefined,
  to_date: filters.to_date || undefined,
}))
// Nothing is shown until a user or an item is chosen (2026-12-22).
const hasChoice = computed(() => filters.user_id !== null || filters.item_ids.length > 0)
const runKey = ref(0)
watch(query, () => runKey.value++)

const sections = computed(() => {
  if (!grouped.value) return [{ key: 'self', title: undefined as string | undefined, headId: undefined as number | undefined }]
  return (props.heads ?? [])
    .filter((h) => filters.head_id === null || h.id === filters.head_id)
    .map((h) => ({ key: `head-${h.id}`, title: h.name as string | undefined, headId: h.id as number | undefined }))
})

const tableColumns = useTableColumns(
  CONSOLIDATED_TABLE_KEY,
  computed(() => (grouped.value ? CONSOLIDATED_COLUMNS.filter((c) => c.key !== 'print') : CONSOLIDATED_COLUMNS)),
)

// ---- The four buttons ------------------------------------------------------

type Action = ConsolidatedPrintKind | 'export'
const running = ref<Action | null>(null)

const PRINT_BODY_CLASS = 'printing-consolidated'
// The PDF's suggested file name.
const FILE_TITLES: Record<ConsolidatedPrintKind, string> = {
  nihaa: 'Nihaa Customer Report',
  customer: 'Customer Report',
  screen: 'Consolidated Reports',
}

interface PrintData {
  kind: ConsolidatedPrintKind
  sections: ConsolidatedSectionData[]
  userName: string | null
  fromDate: string
  toDate: string
  printedAt: string
}
const printData = ref<PrintData | null>(null)

async function run(action: Action) {
  if (running.value || !hasChoice.value) return
  running.value = action
  // As picked now: a filter changed while loading must not relabel the file.
  const picked = {
    query: query.value,
    sections: sections.value,
    userName: pickedUser.value?.name ?? null,
    fromDate: filters.from_date,
    toDate: filters.to_date,
  }
  try {
    // Every head at once (the console has one section per head).
    const data = await Promise.all(
      picked.sections.map((section) =>
        fetchAllConsolidated(source.value.fetch, { ...picked.query, head_id: section.headId }, section.title ?? null)),
    )
    if (action === 'export') {
      const csv = consolidatedCsv(data, tableColumns.columns, {
        fromDate: picked.fromDate,
        toDate: picked.toDate,
        exportedOn: nowTimestamp(),
      })
      // The BOM makes Excel read it as UTF-8.
      downloadCsv(`\uFEFF${csv}`, `consolidated-${todayDateInputValue()}.csv`)
    } else {
      printData.value = {
        kind: action,
        sections: data,
        userName: picked.userName,
        fromDate: picked.fromDate,
        toDate: picked.toDate,
        printedAt: nowTimestamp(),
      }
      await nextTick()
      const pageTitle = document.title
      document.title = FILE_TITLES[action]
      document.body.classList.add(PRINT_BODY_CLASS)
      // afterprint, not right after the call: Safari returns from print() at once.
      window.addEventListener(
        'afterprint',
        () => {
          document.body.classList.remove(PRINT_BODY_CLASS)
          document.title = pageTitle
          printData.value = null
        },
        { once: true },
      )
      window.print()
    }
  } catch (err) {
    toast.show(err instanceof ApiError ? err.message : 'Failed to load the report.', 'error')
  } finally {
    running.value = null
  }
}

// ---- A row's receipt (app only) ----------------------------------------------

const { receipt, printingId, printReceipt } = useStockReceiptPrint()

function printRow(row: ConsolidatedRow) {
  const viewer = pickedUser.value
    ? { userId: pickedUser.value.id, name: pickedUser.value.name }
    : auth.user
      ? { userId: auth.user.user_id, name: auth.user.name }
      : null
  if (viewer) void printReceipt(row.stock_id, viewer, row.no_of_pcs === null ? null : Number(row.no_of_pcs), row.source)
}

// ---- Dropdown lists ------------------------------------------------------------

async function reloadUsers() {
  users.value = await source.value.loadUsers()
  await refreshUserChoices()
}
async function reloadItems() {
  items.value = await source.value.loadItems()
}

onMounted(() => {
  // Non-fatal: the filters just offer fewer options (each has a reload icon).
  void Promise.allSettled([reloadUsers(), reloadItems()])
})

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader title="Consolidated Reports" />

    <BaseCard :padded="false" class="mb-3 p-3">
      <div class="grid gap-x-6 gap-y-2 sm:grid-cols-2">
        <div v-if="grouped" class="sm:col-span-2 sm:w-[calc(50%-0.75rem)]">
          <BaseSelect
            id="report_head"
            v-model="filters.head_id"
            label="Head"
            size="sm"
            placeholder="All heads…"
            :options="headOptions"
          />
        </div>
        <BaseSelect
          id="consolidated_user"
          v-model="filters.user_id"
          label="Users :"
          size="sm"
          placeholder="Choose Users..."
          :options="userOptions"
          :reload="reloadUsers"
        />
        <BaseMultiSelect
          id="consolidated_items"
          v-model="filters.item_ids"
          label="Items"
          size="sm"
          placeholder="Select Items ..."
          :options="itemOptions"
          :reload="reloadItems"
        />
        <BaseInput id="consolidated_from" v-model="filters.from_date" label="From Date" type="date" size="sm" clearable />
        <BaseInput id="consolidated_to" v-model="filters.to_date" label="To Date" type="date" size="sm" clearable />

        <div class="mt-1 flex flex-wrap gap-2">
          <BaseButton :loading="running === 'nihaa'" :disabled="!hasChoice || running !== null" @click="run('nihaa')">Nihaa Customer Report</BaseButton>
          <BaseButton variant="secondary" :loading="running === 'screen'" :disabled="!hasChoice || running !== null" @click="run('screen')">Print</BaseButton>
        </div>
        <div class="mt-1 flex flex-wrap items-center gap-2">
          <BaseButton :loading="running === 'customer'" :disabled="!hasChoice || running !== null" @click="run('customer')">Customer Report</BaseButton>
          <BaseButton variant="secondary" :loading="running === 'export'" :disabled="!hasChoice || running !== null" @click="run('export')">Export</BaseButton>
          <div class="ml-auto"><ColumnPicker :table="tableColumns" /></div>
        </div>
      </div>
    </BaseCard>

    <p v-if="!hasChoice" class="rounded-lg border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500">
      Choose a user or an item to see the report.
    </p>
    <p v-else-if="grouped && !sections.length" class="rounded-lg border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500">
      No heads to report on.
    </p>

    <div v-if="hasChoice" class="flex flex-col gap-3">
      <ConsolidatedResults
        v-for="section in sections"
        :key="section.key"
        :title="section.title"
        :fetch="source.fetch"
        :query="{ ...query, head_id: section.headId }"
        :run-key="runKey"
        :columns="tableColumns.columns"
        :printing-id="printingId"
        @print-row="printRow"
      />
    </div>

    <StockReceiptSlip v-if="receipt" :receipt="receipt" />
    <ConsolidatedReportPrint
      v-if="printData"
      :kind="printData.kind"
      :company-name="companyName"
      :user-name="printData.userName"
      :from-date="printData.fromDate"
      :to-date="printData.toDate"
      :printed-at="printData.printedAt"
      :sections="printData.sections"
      :columns="tableColumns.columns"
    />
  </div>
</template>
