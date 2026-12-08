<script setup lang="ts">
import { computed } from 'vue'
import { formatDateTime } from '@/lib/date'
import { formatBalance, type BalanceSheetColumns } from '@/lib/rolesHistory'
import type { BalanceSheet } from '@/types'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'

/*
| The company group's balance sheet, as the legacy screens lay it out
| (Roles History 2026-12-01, Customers 2026-12-02):
|  - a heading with the user count;
|  - the OUT / TOTAL / IN summary, above and again below the tables;
|  - OUT (left, balance 0 or more) and IN (right, negative), each with a
|    Total row. S.No. runs 1, 2, 3… per table.
| Optional columns (`columns`): the role beside each name, Per(%), Order
| Wgt / Pcs., and pink rows for outside vendors. `testPrefix` names the
| test ids (rh-…, cu-…).
*/
const props = defineProps<{
  sheet: BalanceSheet
  title: string
  columns: BalanceSheetColumns
  testPrefix: string
  refreshing?: boolean
  // Decimals shown: Grams / Purity per row (Employees: 4) and Per(%)
  // (Employees: 1). Totals always up to 4.
  places?: number
  percentPlaces?: number
}>()

const nameLabel = computed(() => (props.columns.withRole ? 'UserName' : 'Name'))
const nameHeading = computed(() => (props.columns.withPhone ? `${nameLabel.value} & Phone` : nameLabel.value))
const columnCount = computed(
  () =>
    5 +
    (props.columns.withPercent ? 1 : 0) +
    (props.columns.withOrders ? 2 : 0) +
    (props.columns.withCash ? 1 : 0) -
    (props.columns.withoutGrams ? 1 : 0),
)
const userCount = computed(() => props.sheet.out.count + props.sheet.in.count)

const sections = computed(
  () =>
    [
      { key: 'out', label: 'OUT', hint: 'They hold our gold', data: props.sheet.out },
      { key: 'in', label: 'IN', hint: 'We owe them', data: props.sheet.in },
    ] as const,
)

const summary = computed(() => [
  { key: 'out', label: 'OUT', grams: props.sheet.out.grams, purity: props.sheet.out.purity, cash: props.sheet.out.cash },
  { key: 'total', label: 'TOTAL', grams: props.sheet.total.grams, purity: props.sheet.total.purity, cash: props.sheet.total.cash },
  { key: 'in', label: 'IN', grams: props.sheet.in.grams, purity: props.sheet.in.purity, cash: props.sheet.in.cash },
])

function shown(value: string | null | undefined, places = 3): string {
  return formatBalance(value, places) || '0'
}
</script>

<template>
  <LoadingOverlay :loading="refreshing">
    <div class="mb-3 flex flex-wrap items-baseline gap-x-3 gap-y-1">
      <h2 class="text-base font-semibold text-slate-900" :data-testid="`${testPrefix}-title`">{{ title }}</h2>
      <span class="text-xs text-slate-500">
        {{ userCount }} {{ userCount === 1 ? 'user' : 'users' }}
        <template v-if="refreshing"> · refreshing…</template>
      </span>
      <span v-if="columns.withVendor" class="ml-auto inline-flex items-center gap-1.5 text-xs text-slate-500">
        <span class="inline-block h-3 w-3 rounded-sm border border-rose-200 bg-rose-50" aria-hidden="true" />
        Outside vendor
      </span>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-3" :data-testid="`${testPrefix}-summary-top`">
      <div
        v-for="tile in summary"
        :key="tile.key"
        class="rounded-lg border bg-white px-4 py-3 text-center"
        :class="
          tile.key === 'out' ? 'border-outflow-200' : tile.key === 'in' ? 'border-inflow-200' : 'border-slate-300 shadow-sm'
        "
      >
        <div
          class="text-xs font-semibold tracking-wide uppercase"
          :class="tile.key === 'out' ? 'text-outflow-700' : tile.key === 'in' ? 'text-inflow-700' : 'text-slate-700'"
        >
          {{ tile.label }}
        </div>
        <div v-if="!columns.withoutGrams" class="mt-1 text-sm tabular-nums text-slate-700">
          Grams <span class="font-semibold text-slate-900">{{ shown(tile.grams, places ?? 3) }}</span>
        </div>
        <div class="text-sm tabular-nums text-slate-700" :class="{ 'mt-1': columns.withoutGrams }">
          Purity <span class="font-semibold text-gold-700">{{ shown(tile.purity, places ?? 3) }}</span>
        </div>
        <div v-if="columns.withCash" class="text-sm tabular-nums text-slate-700">
          Cash Total <span class="font-semibold text-slate-900">{{ shown(tile.cash, 2) }}</span>
        </div>
      </div>
    </div>

    <div class="grid items-start gap-4 xl:grid-cols-2">
      <section
        v-for="section in sections"
        :key="section.key"
        class="overflow-hidden rounded-lg border border-slate-200 bg-white"
        :aria-labelledby="`${testPrefix}_${section.key}_title`"
        :data-testid="`${testPrefix}-${section.key}`"
      >
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-slate-200 px-4 py-3">
          <h3
            :id="`${testPrefix}_${section.key}_title`"
            class="text-sm font-semibold"
            :class="section.key === 'out' ? 'text-outflow-700' : 'text-inflow-700'"
          >
            {{ section.label }}
          </h3>
          <span class="text-xs text-slate-500">{{ section.hint }}</span>
          <span class="ml-auto rounded bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums text-slate-600">
            {{ section.data.count }}
          </span>
        </div>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-slate-200 text-[13px]">
            <thead class="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase">
              <tr>
                <th scope="col" class="px-2.5 py-2 text-right">S.No.</th>
                <th scope="col" class="px-2.5 py-2 text-left">{{ nameHeading }}</th>
                <th v-if="!columns.withoutGrams" scope="col" class="px-2.5 py-2 text-right">Grams</th>
                <th scope="col" class="px-2.5 py-2 text-right">Purity</th>
                <th v-if="columns.withCash" scope="col" class="px-2.5 py-2 text-right">Cash Total</th>
                <th v-if="columns.withPercent" scope="col" class="px-2.5 py-2 text-right">Per(%)</th>
                <th v-if="columns.withOrders" scope="col" class="px-2.5 py-2 text-right">Order Wgt</th>
                <th v-if="columns.withOrders" scope="col" class="px-2.5 py-2 text-right">Pcs.</th>
                <th scope="col" class="px-2.5 py-2 text-left">Date</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <tr v-if="section.data.count === 0">
                <td :colspan="columnCount" class="px-2.5 py-8 text-center text-sm text-slate-500">No users here.</td>
              </tr>
              <tr
                v-for="(row, index) in section.data.rows"
                :key="row.user_id"
                :class="columns.withVendor && row.is_outside_vendor ? 'bg-rose-50' : 'hover:bg-slate-50'"
                :title="columns.withVendor && row.is_outside_vendor ? 'Outside vendor' : undefined"
                :data-outside-vendor="columns.withVendor && row.is_outside_vendor ? 'yes' : undefined"
              >
                <td class="px-2.5 py-1.5 text-right tabular-nums text-slate-500">{{ index + 1 }}</td>
                <td class="px-2.5 py-1.5 font-medium whitespace-nowrap text-slate-800">
                  {{ row.name }}
                  <span v-if="columns.withRole && !columns.withPercent" class="ml-1 text-[11px] font-normal text-slate-400">
                    {{ row.role_name }}
                  </span>
                  <div v-if="columns.withPhone && row.phone_no" class="text-xs font-normal tabular-nums text-slate-500">
                    {{ row.phone_no }}
                  </div>
                </td>
                <td v-if="!columns.withoutGrams" class="px-2.5 py-1.5 text-right tabular-nums">
                  {{ formatBalance(row.grams, places ?? 3) }}
                </td>
                <td class="px-2.5 py-1.5 text-right tabular-nums">{{ formatBalance(row.purity, places ?? 3) }}</td>
                <td v-if="columns.withCash" class="px-2.5 py-1.5 text-right tabular-nums">{{ shown(row.cash, 2) }}</td>
                <td v-if="columns.withPercent" class="px-2.5 py-1.5 text-right tabular-nums text-slate-600">
                  {{ shown(row.percent, percentPlaces ?? 3) }}
                </td>
                <td v-if="columns.withOrders" class="px-2.5 py-1.5 text-right tabular-nums">{{ shown(row.order_weight) }}</td>
                <td v-if="columns.withOrders" class="px-2.5 py-1.5 text-right tabular-nums">{{ row.order_pcs ?? 0 }}</td>
                <td class="px-2.5 py-1.5 whitespace-nowrap text-slate-600">{{ formatDateTime(row.last_txn_date) }}</td>
              </tr>
            </tbody>
            <tfoot v-if="section.data.count > 0" class="bg-slate-50 font-semibold text-slate-900">
              <tr>
                <td class="px-2.5 py-2" />
                <td class="px-2.5 py-2">Total</td>
                <td v-if="!columns.withoutGrams" class="px-2.5 py-2 text-right tabular-nums">{{ shown(section.data.grams, 4) }}</td>
                <td class="px-2.5 py-2 text-right tabular-nums">{{ shown(section.data.purity, 4) }}</td>
                <td v-if="columns.withCash" class="px-2.5 py-2 text-right tabular-nums">{{ shown(section.data.cash, 2) }}</td>
                <td v-if="columns.withPercent" class="px-2.5 py-2" />
                <td v-if="columns.withOrders" class="px-2.5 py-2 text-right tabular-nums">
                  {{ shown(section.data.order_weight, 4) }}
                </td>
                <td v-if="columns.withOrders" class="px-2.5 py-2 text-right tabular-nums">{{ section.data.order_pcs ?? 0 }}</td>
                <td class="px-2.5 py-2" />
              </tr>
            </tfoot>
          </table>
        </div>
      </section>
    </div>

    <div class="mt-4 grid gap-3 sm:grid-cols-3" :data-testid="`${testPrefix}-summary-bottom`">
      <div v-for="tile in summary" :key="tile.key" class="rounded-lg bg-white px-4 py-2 text-center text-sm tabular-nums">
        <span class="font-semibold text-slate-700">{{ tile.label }}</span>
        <template v-if="!columns.withoutGrams">
          · Grams <span class="font-semibold text-inflow-700">{{ shown(tile.grams, places ?? 3) }}</span>
        </template>
        · Purity <span class="font-semibold text-gold-700">{{ shown(tile.purity, places ?? 3) }}</span>
        <template v-if="columns.withCash">
          · Cash Total <span class="font-semibold text-slate-900">{{ shown(tile.cash, 2) }}</span>
        </template>
      </div>
    </div>
  </LoadingOverlay>
</template>
