<script setup lang="ts">
import { computed, ref } from 'vue'
import { CHART_COLORS } from '@/lib/charts'

/*
| Horizontal bars around zero (2026-12-16): the console's purity per head.
| Above zero a blue bar grows right from the zero line, below zero a red one
| grows left, so the sign shows in direction and colour (and the figure
| beside it keeps its minus). Thin bars (12px), rounded only at the data end.
*/
const props = defineProps<{
  rows: { key: string | number; label: string; value: number }[]
  format: (value: number) => string
  label: string
}>()

const positiveMax = computed(() => Math.max(0, ...props.rows.map((r) => r.value)))
const negativeMax = computed(() => Math.max(0, ...props.rows.map((r) => -r.value)))
const span = computed(() => positiveMax.value + negativeMax.value || 1)
/** Where zero sits, 0–100% from the left. */
const zero = computed(() => (negativeMax.value / span.value) * 100)
const active = ref<string | number | null>(null)

function bar(value: number): Record<string, string> {
  const width = `${(Math.abs(value) / span.value) * 100}%`
  return value >= 0
    ? { left: `${zero.value}%`, width, background: CHART_COLORS.positive, borderRadius: '0 4px 4px 0' }
    : { right: `${100 - zero.value}%`, width, background: CHART_COLORS.negative, borderRadius: '4px 0 0 4px' }
}
</script>

<template>
  <ul class="flex flex-col gap-1.5" :aria-label="label" data-testid="diverging-bars">
    <li
      v-for="row in rows"
      :key="row.key"
      tabindex="0"
      :aria-label="`${row.label}: ${format(row.value)}`"
      class="grid grid-cols-[minmax(0,8rem)_minmax(0,1fr)_auto] items-center gap-2 rounded-sm px-1 outline-none focus-visible:bg-slate-50"
      :class="active === row.key ? 'bg-slate-50' : ''"
      @pointerenter="active = row.key"
      @pointerleave="active = null"
      @focus="active = row.key"
      @blur="active = null"
    >
      <span class="truncate text-[13px] text-slate-700" :title="row.label">{{ row.label }}</span>
      <span class="relative h-3" aria-hidden="true">
        <span class="absolute inset-y-[-3px] w-px bg-slate-300" :style="{ left: `${zero}%` }" />
        <span v-if="row.value !== 0" class="absolute inset-y-0" :style="bar(row.value)" />
      </span>
      <span class="min-w-[5.5rem] text-right font-figure text-[13px] text-slate-900 tabular-nums">{{ format(row.value) }}</span>
    </li>
  </ul>
</template>
