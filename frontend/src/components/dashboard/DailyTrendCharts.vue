<script setup lang="ts">
import { computed } from 'vue'
import { ArrowDownLeft, ArrowUpRight } from 'lucide-vue-next'
import ChartCard from '@/components/charts/ChartCard.vue'
import GroupedColumnChart from '@/components/charts/GroupedColumnChart.vue'
import { CHART_COLORS, shortDay, type ColumnSeries } from '@/lib/charts'
import { formatCash, formatGrams } from '@/lib/dashboard'
import { formatDateOnly } from '@/lib/date'
import type { DashboardToday } from '@/types'

/*
| The daily bars (2026-12-16, agreed: the last 7 days): One Day Action's
| totals for each day, stock IN vs OUT in grams and cash Receive vs Pay.
| Two charts, never one with two scales. IN / Receive on the left of each
| day, OUT / Pay on the right; each card's Table switch lists the figures.
*/
const props = defineProps<{ trend: DashboardToday[] }>()

const groups = computed(() =>
  props.trend.map((d) => {
    const title = formatDateOnly(d.date)
    return { key: d.date, label: shortDay(title), title }
  }),
)

const stockSeries = computed<ColumnSeries[]>(() => [
  { key: 'in', label: 'IN', color: CHART_COLORS.in, values: props.trend.map((d) => d.stock.in.grams), counts: props.trend.map((d) => d.stock.in.entries) },
  { key: 'out', label: 'OUT', color: CHART_COLORS.out, values: props.trend.map((d) => d.stock.out.grams), counts: props.trend.map((d) => d.stock.out.entries) },
])

const cashSeries = computed<ColumnSeries[]>(() => [
  { key: 'in', label: 'Receive', color: CHART_COLORS.in, values: props.trend.map((d) => d.cash.in.amount), counts: props.trend.map((d) => d.cash.in.entries) },
  { key: 'out', label: 'Pay', color: CHART_COLORS.out, values: props.trend.map((d) => d.cash.out.amount), counts: props.trend.map((d) => d.cash.out.entries) },
])

const sum = (pick: (d: DashboardToday) => number) => props.trend.reduce((total, d) => total + pick(d), 0)
const grams = (v: number) => `${formatGrams(v)} g`
const legend = (series: ColumnSeries[]) => series.map((s, i) => ({ ...s, icon: i === 0 ? ArrowDownLeft : ArrowUpRight }))
</script>

<template>
  <ChartCard title="Stock in / out" subtitle="Grams per day, last 7 days" test-id="chart-stock-trend">
    <template #legend>
      <ul class="flex gap-3 text-xs text-slate-600">
        <li v-for="s in legend(stockSeries)" :key="s.key" class="flex items-center gap-1">
          <span class="h-2.5 w-2.5 rounded-sm" :style="{ background: s.color }" aria-hidden="true" />
          <component :is="s.icon" class="h-3 w-3" aria-hidden="true" />
          {{ s.label }}
        </li>
      </ul>
    </template>
    <GroupedColumnChart :groups="groups" :series="stockSeries" :format="grams" label="Stock IN and OUT grams per day, last 7 days" />
    <template #table>
      <div class="overflow-x-auto">
        <table class="w-full text-[13px]" data-testid="chart-table">
          <thead>
            <tr class="border-b border-slate-200 text-xs text-slate-500">
              <th scope="col" class="py-1 text-left font-semibold">Date</th>
              <th scope="col" class="py-1 text-right font-semibold">IN g <span class="font-normal">(entries)</span></th>
              <th scope="col" class="py-1 text-right font-semibold">IN purity</th>
              <th scope="col" class="py-1 text-right font-semibold">OUT g <span class="font-normal">(entries)</span></th>
              <th scope="col" class="py-1 text-right font-semibold">OUT purity</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="(d, i) in trend" :key="d.date">
              <td class="py-1 whitespace-nowrap text-slate-700">{{ groups[i].title }}</td>
              <td class="py-1 text-right font-figure tabular-nums">{{ formatGrams(d.stock.in.grams) }} <span class="text-slate-400">({{ d.stock.in.entries }})</span></td>
              <td class="py-1 text-right font-figure text-gold-700 tabular-nums">{{ formatGrams(d.stock.in.purity) }}</td>
              <td class="py-1 text-right font-figure tabular-nums">{{ formatGrams(d.stock.out.grams) }} <span class="text-slate-400">({{ d.stock.out.entries }})</span></td>
              <td class="py-1 text-right font-figure text-gold-700 tabular-nums">{{ formatGrams(d.stock.out.purity) }}</td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="border-t border-slate-200 font-semibold">
              <th scope="row" class="py-1 text-left text-xs text-slate-500 uppercase">Total</th>
              <td class="py-1 text-right font-figure tabular-nums">{{ formatGrams(sum((d) => d.stock.in.grams)) }}</td>
              <td class="py-1 text-right font-figure text-gold-700 tabular-nums">{{ formatGrams(sum((d) => d.stock.in.purity)) }}</td>
              <td class="py-1 text-right font-figure tabular-nums">{{ formatGrams(sum((d) => d.stock.out.grams)) }}</td>
              <td class="py-1 text-right font-figure text-gold-700 tabular-nums">{{ formatGrams(sum((d) => d.stock.out.purity)) }}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </template>
  </ChartCard>

  <ChartCard title="Cash receive / pay" subtitle="Rupees per day, last 7 days" test-id="chart-cash-trend">
    <template #legend>
      <ul class="flex gap-3 text-xs text-slate-600">
        <li v-for="s in legend(cashSeries)" :key="s.key" class="flex items-center gap-1">
          <span class="h-2.5 w-2.5 rounded-sm" :style="{ background: s.color }" aria-hidden="true" />
          <component :is="s.icon" class="h-3 w-3" aria-hidden="true" />
          {{ s.label }}
        </li>
      </ul>
    </template>
    <GroupedColumnChart :groups="groups" :series="cashSeries" :format="formatCash" label="Cash received and paid per day, last 7 days" />
    <template #table>
      <div class="overflow-x-auto">
        <table class="w-full text-[13px]" data-testid="chart-table">
          <thead>
            <tr class="border-b border-slate-200 text-xs text-slate-500">
              <th scope="col" class="py-1 text-left font-semibold">Date</th>
              <th scope="col" class="py-1 text-right font-semibold">Receive <span class="font-normal">(entries)</span></th>
              <th scope="col" class="py-1 text-right font-semibold">Pay <span class="font-normal">(entries)</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="(d, i) in trend" :key="d.date">
              <td class="py-1 whitespace-nowrap text-slate-700">{{ groups[i].title }}</td>
              <td class="py-1 text-right font-figure tabular-nums">{{ formatCash(d.cash.in.amount) }} <span class="text-slate-400">({{ d.cash.in.entries }})</span></td>
              <td class="py-1 text-right font-figure tabular-nums">{{ formatCash(d.cash.out.amount) }} <span class="text-slate-400">({{ d.cash.out.entries }})</span></td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="border-t border-slate-200 font-semibold">
              <th scope="row" class="py-1 text-left text-xs text-slate-500 uppercase">Total</th>
              <td class="py-1 text-right font-figure tabular-nums">{{ formatCash(sum((d) => d.cash.in.amount)) }}</td>
              <td class="py-1 text-right font-figure tabular-nums">{{ formatCash(sum((d) => d.cash.out.amount)) }}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </template>
  </ChartCard>
</template>
