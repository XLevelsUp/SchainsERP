<script setup lang="ts">
import { computed, ref } from 'vue'
import ChartCard from '@/components/charts/ChartCard.vue'
import PieChart from '@/components/charts/PieChart.vue'
import SegmentedSwitch from '@/components/charts/SegmentedSwitch.vue'
import { formatShare, pieLayout, slicePalette } from '@/lib/charts'
import { formatGrams } from '@/lib/dashboard'

/*
| Gold by item (2026-12-16): a pie of the balance by item, with a Purity |
| Grams switch (agreed: both), beside the item table, which is its legend
| and its figures. App: the Stocks page's Head Stocks rows (live); console:
| every head's items added together. Items keep Orders No order.
|
| An item keeps its colour on both measures (one palette, picked from the
| larger of its grams and purity). Past five items, the smallest fold into
| a grey "Other". A pie can't draw below zero: those items stay in the
| table, with their minus and no swatch, and are named under the pie.
| A balance card, so no Columns button.
*/
interface ItemRow {
  item_id: number
  item_name: string
  grams: number
  purity: number
}

const props = withDefaults(
  defineProps<{
    items: ItemRow[]
    totals: { grams: number; purity: number }
    title?: string
    subtitle?: string
    testId?: string
  }>(),
  { title: 'Gold by item', subtitle: undefined, testId: 'dashboard-items' },
)

const measure = ref<'purity' | 'grams'>('purity')

const palette = computed(() =>
  slicePalette(
    props.items.map((item) => ({ key: item.item_id, label: item.item_name, value: Math.max(item.grams, item.purity) })),
  ),
)

const layout = computed(() =>
  pieLayout(
    props.items.map((item) => ({ key: item.item_id, label: item.item_name, value: item[measure.value] })),
    palette.value,
  ),
)

function share(item: ItemRow): string {
  const value = item[measure.value]
  return value > 0 && layout.value.total > 0 ? formatShare(value / layout.value.total) : '–'
}

const grams = (v: number) => `${formatGrams(v)} g`
const purity = (v: number) => `${formatGrams(v)} purity`
const caption = computed(() => [props.subtitle, measure.value === 'purity' ? 'Share of purity' : 'Share of grams'].filter(Boolean).join(' · '))
</script>

<template>
  <ChartCard :title="title" :subtitle="caption" :test-id="testId">
    <template v-if="items.length" #actions>
      <SegmentedSwitch
        v-model="measure"
        :label="`${title}: measure`"
        :options="[
          { value: 'purity', label: 'Purity' },
          { value: 'grams', label: 'Grams' },
        ]"
      />
    </template>

    <p v-if="items.length === 0" class="py-4 text-center text-sm text-slate-500">No items yet.</p>

    <div v-else class="flex flex-wrap items-start gap-4">
      <div class="mx-auto flex flex-col items-center gap-1">
        <PieChart
          :layout="layout"
          :format="measure === 'purity' ? purity : grams"
          :label="`${title} by ${measure}`"
          :size="128"
        />
        <p v-if="layout.belowZero.length" class="max-w-36 text-center text-[11px] text-slate-500" data-testid="pie-below-zero">
          Below zero, not drawn: {{ layout.belowZero.map((p) => p.label).join(', ') }}
        </p>
      </div>

      <table class="min-w-[14rem] flex-1 text-[13px]">
        <thead>
          <tr class="border-b border-slate-200 text-xs text-slate-500">
            <th scope="col" class="py-1 text-left font-semibold">Item</th>
            <th scope="col" class="py-1 text-right font-semibold">Grams</th>
            <th scope="col" class="py-1 text-right font-semibold">Purity</th>
            <th scope="col" class="py-1 pl-2 text-right font-semibold">Share</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="item in items" :key="item.item_id" data-testid="item-row">
            <td class="py-1 text-slate-700">
              <span class="flex items-center gap-1.5">
                <span
                  class="h-2.5 w-2.5 shrink-0 rounded-sm"
                  :style="{ background: layout.colorOf.get(item.item_id) }"
                  aria-hidden="true"
                />
                <span class="truncate">{{ item.item_name }}</span>
              </span>
            </td>
            <td class="py-1 text-right font-figure text-slate-900 tabular-nums">{{ formatGrams(item.grams) }}</td>
            <td class="py-1 text-right font-figure text-gold-700 tabular-nums">{{ formatGrams(item.purity) }}</td>
            <td class="py-1 pl-2 text-right font-figure text-slate-500 tabular-nums">{{ share(item) }}</td>
          </tr>
        </tbody>
        <tfoot>
          <tr class="border-t border-slate-200 font-semibold">
            <th scope="row" class="py-1 text-left text-xs text-slate-500 uppercase">Total</th>
            <td class="py-1 text-right font-figure text-slate-900 tabular-nums">{{ formatGrams(totals.grams) }}</td>
            <td class="py-1 text-right font-figure text-gold-700 tabular-nums">{{ formatGrams(totals.purity) }}</td>
            <td />
          </tr>
        </tfoot>
      </table>
    </div>
  </ChartCard>
</template>
