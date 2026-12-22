<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import ItemsObcbResults from '@/components/reports/ItemsObcbResults.vue'
import ItemsObcbPrint, { type ItemsObcbPrintSection } from '@/components/reports/ItemsObcbPrint.vue'
import { stockReportsApi } from '@/lib/stockReportsApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { itemsApi } from '@/lib/itemsApi'
import { api, ApiError } from '@/lib/api'
import { useCompanyName } from '@/lib/companyName'
import { nowTimestamp } from '@/lib/date'
import { keepIfOffered } from '@/lib/headUsers'
import { useHeadAssignedUsers } from '@/lib/useHeadAssignedUsers'
import { useTableColumns } from '@/lib/useTableColumns'
import {
  fetchAllItemsObcb,
  ITEMS_OBCB_COLUMNS,
  ITEMS_OBCB_TABLE_KEY,
  itemsObcbUserLabel,
  type ItemsObcbFilters,
} from '@/lib/itemsObcb'
import type { ItemsObcbSource, ReportHead } from '@/lib/reportSources'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { Item, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| Items OB & CB — GET /stock/reports/items-obcb (legacy layout 2026-12-22)
|--------------------------------------------------------------------------
| Running opening/closing balance ledger per stock movement, from one
| head's side (or the picked user's), newest first. The legacy screen,
| field for field (lib/itemsObcb.ts): User, Item, From Date, To Date, and
| the table reloads as any of them changes (no Search; the legacy hidden
| times, Party role and Flow are gone, agreed).
|
|  - App: the head is the signed-in user (no head picker).
|  - Admin console (2026-11-24): `heads` is passed, and the report runs once
|    per head into its own section ("grouped by head"), each with its own
|    paging and export; the Head filter narrows it to one head.
|
| Print covers every matching row (browser print dialog); Export is the
| server CSV of every matching row (per head section in the console).
|--------------------------------------------------------------------------
*/

const props = defineProps<{
  // Admin console: its own data source and the heads to report on.
  source?: ItemsObcbSource
  heads?: ReportHead[]
}>()

const source = computed<ItemsObcbSource>(
  () =>
    props.source ?? {
      fetch: stockReportsApi.getItemsObcb,
      exportCsv: stockReportsApi.exportItemsObcb,
      loadUsers: () => userDetailsApi.list(undefined, 'stock'),
      loadItems: () => itemsApi.list(),
    },
)
const grouped = computed(() => props.heads !== undefined)
const companyName = useCompanyName(props.source?.companyApi ?? api)
const auth = useAuthStore()
const toast = useToastStore()

const filters = reactive({
  head_id: null as number | null,
  user_id: null as number | null,
  item_id: null as number | null,
  from_date: '',
  to_date: '',
})

const users = ref<UserDetailListItem[]>([])
const items = ref<Item[]>([])

// The console's Head filter (2026-12-11): once a head is picked, User offers
// only that head and its assigned users (Head lists); a pick no longer
// offered is cleared.
const { choices: userChoices, refresh: refreshUserChoices } = useHeadAssignedUsers({
  allUsers: users,
  headId: () => (source.value.loadUsersOfHead ? filters.head_id : null),
  loadAssigned: (headId) => source.value.loadUsersOfHead?.(headId) ?? Promise.resolve(users.value),
  includeHead: true,
})
const userOptions = computed(() => userChoices.value.map((u) => ({ value: u.id, label: itemsObcbUserLabel(u) })))
watch(userChoices, (list) => {
  filters.user_id = keepIfOffered(filters.user_id, list)
})
const itemOptions = computed(() => items.value.map((i) => ({ value: i.item_id, label: i.item_name })))
const headOptions = computed(() => (props.heads ?? []).map((h) => ({ value: h.id, label: h.name })))
const pickedUser = computed(() => users.value.find((u) => u.id === filters.user_id) ?? null)
const pickedItem = computed(() => items.value.find((i) => i.item_id === filters.item_id)?.item_name ?? null)

// employee_id is only sent once a user is picked; omitting it reports from
// the head's own perspective, the endpoint's default branch.
const query = computed<ItemsObcbFilters>(() => ({
  employee_id: filters.user_id !== null ? `user_${filters.user_id}` : undefined,
  item_id: filters.item_id ?? undefined,
  from_date: filters.from_date || undefined,
  to_date: filters.to_date || undefined,
}))
// Any filter change reloads (dates too: the legacy screen missed those).
const runKey = ref(0)
watch(query, () => runKey.value++)

const loadingCount = ref(0)
const isLoading = computed(() => loadingCount.value > 0)
function onSectionLoading(loading: boolean) {
  loadingCount.value = Math.max(0, loadingCount.value + (loading ? 1 : -1))
}

// One section in the app; in the console one per head (or the one picked).
const sections = computed(() => {
  if (!grouped.value) return [{ key: 'self', title: undefined as string | undefined, headId: undefined as number | undefined }]
  return (props.heads ?? [])
    .filter((h) => filters.head_id === null || h.id === filters.head_id)
    .map((h) => ({ key: `head-${h.id}`, title: h.name as string | undefined, headId: h.id as number | undefined }))
})

/** Whose ledger a section shows: the picked user, else that head (the signed-in one in the app). */
function whoOf(sectionTitle: string | undefined): string | null {
  return pickedUser.value?.name ?? sectionTitle ?? auth.user?.name ?? null
}

const tableColumns = useTableColumns(ITEMS_OBCB_TABLE_KEY, ITEMS_OBCB_COLUMNS)

// ---- Export (the app's; the console exports per head section) --------------

const results = ref<InstanceType<typeof ItemsObcbResults>[]>([])
const isExporting = computed(() => results.value.some((r) => r?.isExporting))
function exportCsv() {
  void results.value[0]?.exportCsv()
}

// ---- Print: every matching row, through the browser's print dialog ---------

const PRINT_BODY_CLASS = 'printing-items-obcb'
interface PrintData {
  sections: ItemsObcbPrintSection[]
  itemName: string | null
  fromDate: string
  toDate: string
  printedAt: string
}
const printData = ref<PrintData | null>(null)
const isPrinting = ref(false)

async function print() {
  if (isPrinting.value) return
  isPrinting.value = true
  // As picked now: a filter changed while loading must not relabel the print.
  const picked = { query: query.value, sections: sections.value, itemName: pickedItem.value, fromDate: filters.from_date, toDate: filters.to_date }
  try {
    const data = await Promise.all(
      picked.sections.map(async (section) => ({
        headName: section.title ?? null,
        who: whoOf(section.title),
        rows: await fetchAllItemsObcb(source.value.fetch, { ...picked.query, head_id: section.headId }),
      })),
    )
    printData.value = { sections: data, itemName: picked.itemName, fromDate: picked.fromDate, toDate: picked.toDate, printedAt: nowTimestamp() }
    await nextTick()
    const pageTitle = document.title
    document.title = 'Items OB CB Report'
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
  } catch (err) {
    toast.show(err instanceof ApiError ? err.message : 'Failed to load the report.', 'error')
  } finally {
    isPrinting.value = false
  }
}

async function loadLookups() {
  try {
    const [usersData, itemsData] = await Promise.all([source.value.loadUsers(), source.value.loadItems()])
    users.value = usersData
    items.value = itemsData
  } catch {
    // Non-fatal — the filters just offer fewer options.
  }
}

async function reloadUsers() {
  users.value = await source.value.loadUsers()
  await refreshUserChoices()
}
async function reloadItems() {
  items.value = await source.value.loadItems()
}

onMounted(loadLookups)

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader
      title="Items OB &amp; CB"
      :description="
        grouped
          ? 'Running opening and closing balances per stock movement, for each head.'
          : 'Running opening and closing balances per stock movement, for the signed-in head.'
      "
    />

    <BaseCard class="mb-3">
      <div class="grid gap-x-3 gap-y-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
        <BaseSelect
          v-if="grouped"
          id="report_head"
          v-model="filters.head_id"
          label="Head"
          size="sm"
          placeholder="All heads…"
          :options="headOptions"
        />
        <BaseSelect
          id="items_obcb_user"
          v-model="filters.user_id"
          label="User"
          size="sm"
          placeholder="Select User ..."
          :options="userOptions"
          :reload="reloadUsers"
        />
        <BaseSelect
          id="items_obcb_item"
          v-model="filters.item_id"
          label="Item"
          size="sm"
          placeholder="Select Item ..."
          :options="itemOptions"
          :reload="reloadItems"
        />
        <BaseInput v-model="filters.from_date" label="From Date" type="date" size="sm" clearable />
        <BaseInput v-model="filters.to_date" label="To Date" type="date" size="sm" clearable />

        <!-- Compact: the buttons take the last free cells of the filter grid. -->
        <div class="flex flex-wrap items-end justify-end gap-2 sm:col-span-full xl:col-[span_2/-1] xl:self-end">
          <BaseButton variant="secondary" type="button" :loading="isPrinting" :disabled="isPrinting || isLoading" @click="print">
            Print
          </BaseButton>
          <BaseButton
            v-if="!grouped"
            variant="secondary"
            type="button"
            :disabled="isExporting || isLoading"
            @click="exportCsv"
          >
            {{ isExporting ? 'Exporting…' : 'Export' }}
          </BaseButton>
        </div>
      </div>
    </BaseCard>

    <p v-if="grouped && !sections.length" class="rounded-lg border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500">
      No heads to report on.
    </p>

    <div class="flex flex-col gap-3">
      <ItemsObcbResults
        v-for="section in sections"
        :key="section.key"
        ref="results"
        :title="section.title"
        :fetch="source.fetch"
        :export-csv="source.exportCsv"
        :query="{ ...query, head_id: section.headId }"
        :run-key="runKey"
        :table="tableColumns"
        :who="whoOf(section.title)"
        :item-name="pickedItem"
        @loading="onSectionLoading"
      />
    </div>

    <ItemsObcbPrint
      v-if="printData"
      :company-name="companyName"
      :item-name="printData.itemName"
      :from-date="printData.fromDate"
      :to-date="printData.toDate"
      :printed-at="printData.printedAt"
      :sections="printData.sections"
      :columns="tableColumns.columns"
    />
  </div>
</template>
