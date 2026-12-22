<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { Download, Info, RefreshCw, Settings } from 'lucide-vue-next'
import type { RouteLocationRaw } from 'vue-router'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import CompanyLocked from '@/components/company/CompanyLocked.vue'
import SpecialPasswordDialog from '@/admin/components/SpecialPasswordDialog.vue'
import { specialPasswordMessage, useCompanyLoad } from '@/lib/companyPassword'
import {
  answerFormula,
  closingStockApi,
  closingStockCsv,
  comparisonFormula,
  comparisonLabel,
  gold,
  itemSettingError,
  money,
  rupees,
  nil,
  perGramPriceError,
  totalFormula,
  type ClosingStockExport,
} from '@/lib/closingStock'
import { todayDateInputValue } from '@/lib/date'
import { downloadCsv } from '@/lib/rolesHistory'
import type { ClosingStockSource } from '@/lib/reportSources'
import { wastagePath } from '@/lib/wastageReport'
import type { ClosingStockItemSetting, ClosingStockPendingLine, ClosingStockResult, WastageKind } from '@/types'

/*
|--------------------------------------------------------------------------
| Closing Stock — GET /stock/reports/closing-stock (app, heads only),
| /admin/reports/closing-stock (console), 2026-12-02
|--------------------------------------------------------------------------
| The legacy "Closing Stock" screen for one day: the Closing Stock section
| (wastage, expense, salary, … → Total, Answer, Closing Stock), the
| Comparison with the Role Wise reports, the Head Wise Report (the gear opens
| Item Settings) and the Role Wise Cash / Gold Reports.
|
| Every request needs the special password: opening the page, a date
| change, Refresh, each Export, and the two settings (Per Gram Price, Item
| Settings), which answer with the refreshed report.
|
| Pending (agreed 2026-12-02): Daily Wastage / Daily Gold Wastage (0 until
| the Wastage Report pages are built), Stone Stock, Gms Stone Out, the fifth
| Answer term, Save Page and Add Initial Stock (so Prev Day Stock is 0). The
| red / orange badges and the ✓ buttons are left out.
|--------------------------------------------------------------------------
*/

const props = defineProps<{ source?: ClosingStockSource }>()

const source = computed<ClosingStockSource>(
  () =>
    props.source ?? {
      fetch: closingStockApi.get,
      setPerGramPrice: closingStockApi.setPerGramPrice,
      setItemSettings: closingStockApi.setItemSettings,
    },
)
const isConsole = computed(() => !!props.source)
const base = computed(() => (isConsole.value ? '/admin' : ''))

const date = ref(todayDateInputValue())

type Action =
  | { kind: 'load' }
  | { kind: 'export'; what: ClosingStockExport }
  | { kind: 'rate'; value: string }
  | { kind: 'items'; items: ClosingStockItemSetting[] }

let action: Action = { kind: 'load' }
const actionKind = ref<Action['kind']>('load')

function run(next: Action) {
  action = next
  actionKind.value = next.kind
  requestLoad()
}

const { result, isLoading, loadError, prompt, promptError, requestLoad, confirm, cancel } =
  useCompanyLoad<ClosingStockResult>({
    fetch: (specialPassword) => {
      const day = date.value || todayDateInputValue()
      if (action.kind === 'rate') return source.value.setPerGramPrice(day, action.value, specialPassword)
      if (action.kind === 'items') return source.value.setItemSettings(day, action.items, specialPassword)
      return source.value.fetch(day, specialPassword)
    },
    onLoaded: (data) => {
      date.value = data.date
      if (action.kind === 'export') {
        downloadCsv(closingStockCsv(action.what, data), `${action.what}-${data.date}.csv`)
      }
      if (action.kind === 'rate') rateOpen.value = false
      if (action.kind === 'items') itemsOpen.value = false
      action = { kind: 'load' }
      actionKind.value = 'load'
    },
    onCancel: () => {
      // A date change the prompt didn't load goes back to the day shown.
      if (action.kind === 'load' && result.value) date.value = result.value.date
      action = { kind: 'load' }
      actionKind.value = 'load'
    },
  })

watch(date, (value) => {
  if (!value) {
    date.value = todayDateInputValue()
    return
  }
  if (result.value && value !== result.value.date && !prompt.value) run({ kind: 'load' })
})

const confirmLabel = computed(() => {
  if (actionKind.value === 'export') return 'Load & export'
  if (actionKind.value === 'rate' || actionKind.value === 'items') return 'Save'
  return 'Load'
})

// Per Gram Price: today's gold rate, one value.
const rateOpen = ref(false)
const rateInput = ref('')
const rateError = ref('')
function openRate() {
  rateInput.value = result.value?.per_gram_price ? money(result.value.per_gram_price) : ''
  rateError.value = ''
  rateOpen.value = true
}
function saveRate() {
  rateError.value = perGramPriceError(rateInput.value)
  if (!rateError.value) run({ kind: 'rate', value: rateInput.value.trim() })
}

// Item Settings (the Head Wise gear): the % each item counts at.
const itemsOpen = ref(false)
const itemInputs = reactive<Record<number, string>>({})
const itemErrors = computed(() =>
  Object.fromEntries(Object.entries(itemInputs).map(([id, value]) => [id, itemSettingError(value)])),
)
const itemsInvalid = computed(() => Object.values(itemErrors.value).some((e) => e !== ''))
function openItems() {
  for (const key of Object.keys(itemInputs)) delete itemInputs[Number(key)]
  for (const item of result.value?.head_wise.items ?? []) {
    itemInputs[item.item_id] = item.touch === null ? '' : gold(item.touch)
  }
  itemsOpen.value = true
}
function saveItems() {
  if (itemsInvalid.value) return
  run({
    kind: 'items',
    items: Object.entries(itemInputs).map(([id, value]) => ({
      item_id: Number(id),
      touch: value.trim() === '' ? null : value.trim(),
    })),
  })
}

// The ⓘ links: each line's report page, on the day. Null = its page isn't built yet.
function expenseLink(day: string): RouteLocationRaw | null {
  // The console has no cash transactions page.
  return isConsole.value ? null : { path: '/cash-transactions-report', query: { type: 'EXPENSE,AUTO_ENTRY', from_date: day, to_date: day } }
}
// The Wastage Report / Gold Wastage Report on the day (2026-12-03).
function wastageLink(kind: WastageKind, day: string): RouteLocationRaw {
  return { path: wastagePath(kind, base.value), query: { from_date: day, to_date: day } }
}
function completeHistoryLink(day: string): RouteLocationRaw {
  return { path: `${base.value}/company/completed-history`, query: { date: day } }
}
function rolesHistoryLink(roleId: number): RouteLocationRaw {
  return { path: `${base.value}/company/roles-history`, query: { role_id: String(roleId) } }
}

function pendingText(line: ClosingStockPendingLine): string {
  return `${gold(line.purity)} ( ${gold(line.grams)} G )`
}

const r = computed(() => result.value)

onMounted(() => run({ kind: 'load' }))

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader title="Closing Stock" description="The day's closing stock, compared with what every role holds.">
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="run({ kind: 'load' })">Refresh</BaseButton>
      </template>
    </PageHeader>

    <BaseCard class="mb-3">
      <div class="grid items-end gap-3 md:grid-cols-[minmax(0,14rem)_minmax(0,1fr)_auto]">
        <BaseInput id="cs_date" v-model="date" label="Date" type="date" size="sm" :disabled="isLoading" />
        <BaseInput
          id="cs_remarks"
          model-value=""
          label="Remarks"
          size="sm"
          placeholder="Saved with the page (coming soon)"
          disabled
        />
        <BaseButton
          data-testid="cs-save-page"
          disabled
          title="Save Page waits for its rules"
        >Save Page</BaseButton>
      </div>
      <div class="mt-3 flex flex-wrap items-center justify-end gap-2">
        <BaseButton
          variant="secondary"
          data-testid="cs-add-initial-stock"
          disabled
          title="Add Initial Stock waits for the saving rules"
        >Add Initial Stock</BaseButton>
        <BaseButton
          variant="secondary"
          data-testid="cs-per-gram-price"
          :disabled="!r || isLoading"
          title="Change today's gold rate"
          @click="openRate"
        >
          Per Gram Price : {{ r?.per_gram_price ? money(r.per_gram_price) : 'not set' }}
        </BaseButton>
      </div>
    </BaseCard>

    <p v-if="loadError" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
      {{ loadError }}
    </p>

    <CompanyLocked v-if="!r" page-title="Closing Stock" :loading="isLoading" :prompting="!!prompt" @ask="run({ kind: 'load' })" />

    <LoadingOverlay v-else :loading="isLoading">
      <div
        class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800"
        data-testid="cs-pending-note"
      >
        Still to come: Stone Stock, Gms Stone Out, the fifth Answer term, and Save Page / Add Initial Stock. Until
        then they count as 0, so Prev Day Stock is 0.
      </div>
      <p
        v-if="!r.per_gram_price"
        class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800"
        data-testid="cs-no-rate"
      >
        Set the Per Gram Price to work out the figures that convert cash to gold.
      </p>

      <!-- Closing Stock -->
      <section class="mb-3" aria-labelledby="cs_closing_title">
        <h2 id="cs_closing_title" class="mb-2 text-sm font-semibold text-slate-900">
          Closing Stock <span v-if="isLoading" class="ml-2 text-xs font-normal text-slate-500">refreshing…</span>
        </h2>
        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
          <table class="min-w-full divide-y divide-slate-100 text-[13px]" data-testid="cs-closing-table">
            <tbody class="divide-y divide-slate-100">
              <tr>
                <th scope="row" class="w-1/3 px-3 py-2 text-left font-medium text-slate-700">Daily Wastage</th>
                <td class="px-3 py-2 tabular-nums" data-testid="cs-daily-wastage">
                  {{ pendingText(r.closing.daily_wastage) }}
                  <RouterLink
                    :to="wastageLink('fitem', r.date)"
                    class="ml-1 inline-flex align-middle text-sky-600 hover:text-sky-800"
                    title="The day's Wastage Report"
                    aria-label="Open the day's Wastage Report"
                  ><Info class="h-4 w-4" /></RouterLink>
                </td>
              </tr>
              <tr>
                <th scope="row" class="px-3 py-2 text-left font-medium text-slate-700">Daily Gold Wastage</th>
                <td class="px-3 py-2 tabular-nums" data-testid="cs-daily-gold-wastage">
                  {{ pendingText(r.closing.daily_gold_wastage) }}
                  <RouterLink
                    :to="wastageLink('gold', r.date)"
                    class="ml-1 inline-flex align-middle text-sky-600 hover:text-sky-800"
                    title="The day's Gold Wastage Report (GOLD)"
                    aria-label="Open the day's Gold Wastage Report"
                  ><Info class="h-4 w-4" /></RouterLink>
                </td>
              </tr>
              <tr>
                <th scope="row" class="px-3 py-2 text-left font-medium text-slate-700">Per Day Expense</th>
                <td class="px-3 py-2 tabular-nums" data-testid="cs-expense">
                  {{ money(r.closing.per_day_expense) }}
                  <RouterLink
                    v-if="expenseLink(r.date)"
                    :to="expenseLink(r.date)!"
                    class="ml-1 inline-flex align-middle text-sky-600 hover:text-sky-800"
                    title="The day's expenses in Cash Transactions"
                    aria-label="Open the day's expenses"
                  ><Info class="h-4 w-4" /></RouterLink>
                </td>
              </tr>
              <tr>
                <th scope="row" class="px-3 py-2 text-left font-medium text-slate-700">Per Day Salary</th>
                <td class="px-3 py-2 tabular-nums" data-testid="cs-salary">
                  {{ rupees(r.closing.per_day_salary) }}
                  <!-- Salary lives in the console (2026-12-10). -->
                  <RouterLink
                    v-if="isConsole"
                    to="/admin/salary/details"
                    class="ml-1 inline-flex align-middle text-sky-600 hover:text-sky-800"
                    title="Salary Details"
                    aria-label="Open Salary Details"
                  ><Info class="h-4 w-4" /></RouterLink>
                  <Info v-else class="ml-1 inline h-4 w-4 text-slate-300" aria-label="Salary is kept in the admin console" />
                </td>
              </tr>
              <tr>
                <th scope="row" class="px-3 py-2 text-left font-medium text-slate-700">Stone Stock</th>
                <td class="px-3 py-2 tabular-nums">
                  {{ pendingText(r.closing.stone_stock) }}
                  <span class="ml-2 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-medium text-amber-800">pending</span>
                </td>
              </tr>
              <tr>
                <th scope="row" class="px-3 py-2 text-left font-medium text-slate-700">Gms Stone Out</th>
                <td class="px-3 py-2 tabular-nums">
                  {{ pendingText(r.closing.gms_stone_out) }}
                  <span class="ml-2 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-medium text-amber-800">pending</span>
                </td>
              </tr>
              <tr>
                <th scope="row" class="px-3 py-2 text-left font-medium text-slate-700">Complete History Closing Purity</th>
                <td class="px-3 py-2 tabular-nums">
                  {{ r.closing.complete_history_purity }}
                  <RouterLink
                    :to="completeHistoryLink(r.date)"
                    class="ml-1 inline-flex align-middle text-sky-600 hover:text-sky-800"
                    title="The day's completes in Completed History Report"
                    aria-label="Open the day's completed history"
                  ><Info class="h-4 w-4" /></RouterLink>
                </td>
              </tr>
              <tr class="bg-slate-50">
                <th scope="row" class="px-3 py-2 text-left font-semibold text-slate-900">Total</th>
                <td class="px-3 py-2 tabular-nums" data-testid="cs-total">{{ totalFormula(r) ?? '—' }}</td>
              </tr>
              <tr class="bg-slate-50">
                <th scope="row" class="px-3 py-2 text-left font-semibold text-slate-900">Answer</th>
                <td class="px-3 py-2 tabular-nums" data-testid="cs-answer">{{ answerFormula(r) ?? '—' }}</td>
              </tr>
              <tr class="bg-slate-50">
                <th scope="row" class="px-3 py-2 text-left font-semibold text-slate-900">Prev Day Stock</th>
                <td class="px-3 py-2 tabular-nums">
                  {{ gold(r.closing.prev_day_stock) }}
                  <span v-if="r.closing.prev_day_stock_pending" class="ml-2 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-medium text-amber-800">
                    pending: comes with Save Page
                  </span>
                </td>
              </tr>
              <tr class="bg-slate-50">
                <th scope="row" class="px-3 py-2 text-left font-semibold text-slate-900">Closing Stock</th>
                <td class="px-3 py-2 font-semibold tabular-nums text-slate-900" data-testid="cs-closing-stock">
                  {{ r.closing.closing_stock === null ? '—' : gold(r.closing.closing_stock) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Comparison -->
      <section class="mb-3" aria-labelledby="cs_comparison_title">
        <h2 id="cs_comparison_title" class="mb-2 text-sm font-semibold text-slate-900">Comparison</h2>
        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
          <table class="min-w-full divide-y divide-slate-100 text-[13px]" data-testid="cs-comparison-table">
            <tbody class="divide-y divide-slate-100">
              <tr>
                <th scope="row" class="w-1/2 px-3 py-2 text-left font-medium text-slate-700">Role Wise Cash Report</th>
                <td class="px-3 py-2 tabular-nums">{{ r.comparison.role_cash === null ? '—' : gold(r.comparison.role_cash) }}</td>
              </tr>
              <tr>
                <th scope="row" class="px-3 py-2 text-left font-medium text-slate-700">Role Wise Gold Report</th>
                <td class="px-3 py-2 tabular-nums">{{ gold(r.comparison.role_gold) }}</td>
              </tr>
              <tr>
                <th scope="row" class="px-3 py-2 text-left font-medium text-slate-700">Actual Closing Stock</th>
                <td class="px-3 py-2 tabular-nums">{{ r.comparison.actual === null ? '—' : gold(r.comparison.actual) }}</td>
              </tr>
              <tr class="bg-slate-50">
                <th scope="row" class="px-3 py-2 text-left font-semibold text-slate-900">{{ comparisonFormula(r) ?? 'Answer' }}</th>
                <td
                  class="px-3 py-2 font-semibold tabular-nums"
                  :class="r.comparison.status === 'shortage' ? 'text-outflow-700' : r.comparison.status === 'excess' ? 'text-inflow-700' : 'text-slate-900'"
                  data-testid="cs-comparison-answer"
                >
                  <template v-if="r.comparison.difference === null">—</template>
                  <template v-else>
                    {{ gold(r.comparison.difference) }}<template v-if="r.comparison.status"> ( {{ comparisonLabel(r.comparison.status) }} )</template>
                  </template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Head Wise Report -->
      <section class="mb-3" aria-labelledby="cs_head_title">
        <div class="mb-2 flex flex-wrap items-center gap-2">
          <h2 id="cs_head_title" class="text-sm font-semibold text-slate-900">Head Wise Report</h2>
          <button
            type="button"
            class="rounded-md border border-slate-200 bg-white p-1 text-slate-600 hover:bg-slate-50 disabled:opacity-50"
            title="Item Settings"
            aria-label="Item Settings"
            data-testid="cs-item-settings"
            :disabled="isLoading"
            @click="openItems"
          ><Settings class="h-4 w-4" /></button>
          <BaseButton variant="secondary" :icon="Download" :disabled="isLoading" @click="run({ kind: 'export', what: 'head-wise' })">
            Export
          </BaseButton>
        </div>
        <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
          <table class="min-w-full divide-y divide-slate-200 text-[13px]" data-testid="cs-head-wise-table">
            <thead class="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
              <tr>
                <th scope="col" class="px-2.5 py-2 text-left">Heads</th>
                <th v-for="item in r.head_wise.items" :key="item.item_id" scope="col" class="px-2.5 py-2 text-right whitespace-nowrap">
                  {{ item.item_name }}
                </th>
                <th scope="col" class="px-2.5 py-2 text-right">Total</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="r.head_wise.heads.length === 0">
                <td :colspan="r.head_wise.items.length + 2" class="px-2.5 py-6 text-center text-sm text-slate-500">No heads yet.</td>
              </tr>
              <tr v-for="head in r.head_wise.heads" :key="head.user_id" class="hover:bg-slate-50">
                <th scope="row" class="px-2.5 py-1.5 text-left font-medium whitespace-nowrap text-slate-800">{{ head.name }}</th>
                <td
                  v-for="cell in head.cells"
                  :key="cell.item_id"
                  class="px-2.5 py-1.5 text-right tabular-nums"
                  :class="cell.grams === null ? 'text-slate-400' : 'text-slate-700'"
                >{{ nil(cell.grams) }}</td>
                <td class="px-2.5 py-1.5 text-right font-semibold tabular-nums text-slate-900">{{ gold(head.total) }}</td>
              </tr>
            </tbody>
            <tfoot class="divide-y divide-slate-100 bg-slate-50 tabular-nums">
              <tr class="font-semibold text-slate-900">
                <th scope="row" class="px-2.5 py-2 text-left">Total</th>
                <td v-for="item in r.head_wise.items" :key="item.item_id" class="px-2.5 py-2 text-right">{{ nil(item.total) }}</td>
                <td />
              </tr>
              <tr class="text-slate-700">
                <th scope="row" class="px-2.5 py-2 text-left font-semibold">Touch</th>
                <td
                  v-for="item in r.head_wise.items"
                  :key="item.item_id"
                  class="px-2.5 py-2 text-right whitespace-nowrap"
                  :class="item.touch === null ? 'text-amber-700' : ''"
                  :title="item.touch === null ? 'Not set in Item Settings: counts as 0' : undefined"
                >{{ item.touch === null ? 'not set' : gold(item.touch) }}</td>
                <td />
              </tr>
              <tr class="font-semibold text-slate-900">
                <th scope="row" class="px-2.5 py-2 text-left">Answer</th>
                <td v-for="item in r.head_wise.items" :key="item.item_id" class="px-2.5 py-2 text-right">{{ nil(item.answer) }}</td>
                <td />
              </tr>
              <tr class="font-semibold text-slate-900">
                <th scope="row" class="px-2.5 py-2 text-left">Grand Total</th>
                <td :colspan="r.head_wise.items.length + 1" class="px-2.5 py-2 text-center" data-testid="cs-grand-total">
                  {{ gold(r.head_wise.grand_total) }}
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>

      <!-- Role Wise Cash Report -->
      <section class="mb-3" aria-labelledby="cs_cash_title">
        <div class="mb-2 flex flex-wrap items-center gap-2">
          <h2 id="cs_cash_title" class="text-sm font-semibold text-slate-900">Role Wise Cash Report</h2>
          <BaseButton variant="secondary" :icon="Download" :disabled="isLoading" @click="run({ kind: 'export', what: 'role-cash' })">
            Export
          </BaseButton>
        </div>
        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
          <table class="min-w-full divide-y divide-slate-200 text-[13px]" data-testid="cs-role-cash-table">
            <thead class="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
              <tr>
                <th scope="col" class="px-2.5 py-2 text-left">Roles</th>
                <th scope="col" class="px-2.5 py-2 text-right">Cash Total</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="row in r.role_cash.rows" :key="row.key" class="hover:bg-slate-50">
                <th scope="row" class="px-2.5 py-1.5 text-left font-medium text-slate-800">{{ row.label }}</th>
                <td class="px-2.5 py-1.5 text-right tabular-nums" :class="row.total === null ? 'text-slate-400' : 'text-slate-700'">
                  {{ nil(row.total, 2) }}
                </td>
              </tr>
            </tbody>
            <tfoot class="divide-y divide-slate-100 bg-slate-50 font-semibold text-slate-900 tabular-nums">
              <tr>
                <th scope="row" class="px-2.5 py-2 text-left">Total</th>
                <td class="px-2.5 py-2 text-right">{{ money(r.role_cash.total) }}</td>
              </tr>
              <tr>
                <th scope="row" class="px-2.5 py-2 text-left">
                  Answer ({{ money(r.role_cash.total) }}/{{ r.per_gram_price ? money(r.per_gram_price) : '—' }})
                </th>
                <td class="px-2.5 py-2 text-right" data-testid="cs-role-cash-answer">
                  {{ r.role_cash.answer === null ? '—' : gold(r.role_cash.answer) }}
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>

      <!-- Role Wise Gold Report -->
      <section class="mb-3" aria-labelledby="cs_gold_title">
        <div class="mb-2 flex flex-wrap items-center gap-2">
          <h2 id="cs_gold_title" class="text-sm font-semibold text-slate-900">Role Wise Gold Report</h2>
          <BaseButton variant="secondary" :icon="Download" :disabled="isLoading" @click="run({ kind: 'export', what: 'role-gold' })">
            Export
          </BaseButton>
        </div>
        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
          <table class="min-w-full divide-y divide-slate-200 text-[13px]" data-testid="cs-role-gold-table">
            <thead class="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
              <tr>
                <th scope="col" class="px-2.5 py-2 text-left">Roles</th>
                <th scope="col" class="px-2.5 py-2 text-right">Gold Total</th>
                <th scope="col" class="w-20 px-2.5 py-2 text-center">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-for="row in r.role_gold.rows" :key="row.role_id" class="hover:bg-slate-50">
                <th scope="row" class="px-2.5 py-1.5 text-left font-medium text-slate-800">{{ row.label }}</th>
                <td class="px-2.5 py-1.5 text-right tabular-nums" :class="row.total === null ? 'text-slate-400' : 'text-slate-700'">
                  {{ nil(row.total) }}
                </td>
                <td class="px-2.5 py-1.5 text-center">
                  <RouterLink
                    :to="rolesHistoryLink(row.role_id)"
                    class="inline-flex text-sky-600 hover:text-sky-800"
                    :title="`${row.label} in Roles History`"
                    :aria-label="`Open ${row.label} in Roles History`"
                  ><Info class="h-4 w-4" /></RouterLink>
                </td>
              </tr>
            </tbody>
            <tfoot class="bg-slate-50 font-semibold text-slate-900 tabular-nums">
              <tr>
                <th scope="row" class="px-2.5 py-2 text-left">Total</th>
                <td class="px-2.5 py-2 text-right" data-testid="cs-role-gold-total">{{ gold(r.role_gold.total) }}</td>
                <td />
              </tr>
            </tfoot>
          </table>
        </div>
      </section>
    </LoadingOverlay>

    <BaseModal v-if="rateOpen && !prompt" title="Per Gram Price" max-width="max-w-sm" @close="rateOpen = false">
      <form class="flex flex-col gap-3" @submit.prevent="saveRate">
        <BaseInput
          id="cs_rate"
          v-model="rateInput"
          label="Per gram price (₹)"
          inputmode="decimal"
          :error="rateError"
          autocomplete="off"
        />
        <p class="text-xs text-slate-500">Today's gold rate. Every cash-to-gold figure on this page uses it.</p>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" type="button" @click="rateOpen = false">Cancel</BaseButton>
          <BaseButton type="submit">Save</BaseButton>
        </div>
      </form>
    </BaseModal>

    <BaseModal v-if="itemsOpen && !prompt" title="Item Settings" max-width="max-w-lg" @close="itemsOpen = false">
      <form class="flex flex-col gap-3" data-testid="cs-item-settings-form" @submit.prevent="saveItems">
        <p class="text-xs text-slate-500">
          The % each item counts at in the Head Wise Report (0 to 100). Leave one empty to unset it: it then counts as 0.
        </p>
        <div class="grid max-h-[60vh] gap-3 overflow-y-auto pr-1">
          <BaseInput
            v-for="item in r?.head_wise.items ?? []"
            :id="`cs_item_${item.item_id}`"
            :key="item.item_id"
            v-model="itemInputs[item.item_id]"
            :label="item.item_name"
            size="sm"
            inputmode="decimal"
            placeholder="not set"
            :error="itemErrors[item.item_id]"
            autocomplete="off"
          />
        </div>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" type="button" @click="itemsOpen = false">Cancel</BaseButton>
          <BaseButton type="submit" :disabled="itemsInvalid">Save</BaseButton>
        </div>
      </form>
    </BaseModal>

    <SpecialPasswordDialog
      v-if="prompt"
      title="Closing Stock"
      :message="specialPasswordMessage('Closing Stock', isConsole)"
      :confirm-label="confirmLabel"
      :submitting="isLoading"
      :error="promptError"
      @confirm="confirm"
      @cancel="cancel"
    />
  </div>
</template>
