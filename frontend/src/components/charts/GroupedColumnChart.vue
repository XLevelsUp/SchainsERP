<script setup lang="ts">
import { computed, ref } from 'vue'
import { formatAxis, niceTicks, type ColumnSeries } from '@/lib/charts'

/*
| Grouped columns (2026-12-16): one group per day, one column per series
| (IN, OUT). Thin columns (at most 16px), 4px rounded tops on one baseline,
| a 2px gap between neighbours, hairline gridlines on clean ticks. Each
| group is the hover / focus target and its tooltip lists every series.
| Built in HTML, so it stays sharp at any card width. `height` is the
| plot's least height: in a flex column it grows to fill the space.
*/
const props = withDefaults(
  defineProps<{
    groups: { key: string; label: string; title: string }[]
    series: ColumnSeries[]
    format: (value: number) => string
    label: string
    height?: number
  }>(),
  { height: 140 },
)

const ticks = computed(() => niceTicks(Math.max(0, ...props.series.flatMap((s) => s.values))))
const axisMax = computed(() => ticks.value[ticks.value.length - 1] || 1)
const pct = (v: number) => `${Math.max(0, Math.min(100, (v / axisMax.value) * 100))}%`

const active = ref<number | null>(null)

function groupName(i: number): string {
  const parts = props.series.map((s) => `${s.label} ${props.format(s.values[i] ?? 0)}`)
  return `${props.groups[i].title}: ${parts.join(', ')}`
}
</script>

<template>
  <figure class="m-0 flex flex-1 flex-col" :aria-label="label" data-testid="column-chart">
    <div class="flex flex-1 gap-2">
      <!-- Y axis (its last line's height is the X axis row) -->
      <div class="flex w-10 shrink-0 flex-col" aria-hidden="true">
        <div class="relative flex-1 text-right text-[10px] text-slate-500 tabular-nums" :style="{ minHeight: `${height}px` }">
          <span v-for="t in ticks" :key="t" class="absolute right-0 translate-y-1/2" :style="{ bottom: pct(t) }">{{ formatAxis(t) }}</span>
        </div>
        <div class="mt-1 h-[15px]" />
      </div>

      <div class="relative flex min-w-0 flex-1 flex-col">
        <!-- Gridlines and baseline -->
        <div class="pointer-events-none absolute inset-x-0 top-0 bottom-[19px]" aria-hidden="true">
          <div
            v-for="t in ticks"
            :key="t"
            class="absolute inset-x-0 h-px"
            :class="t === 0 ? 'bg-slate-300' : 'bg-slate-100'"
            :style="{ bottom: pct(t) }"
          />
        </div>

        <!-- Columns -->
        <div class="relative flex flex-1" :style="{ minHeight: `${height}px` }">
          <div
            v-for="(group, i) in groups"
            :key="group.key"
            tabindex="0"
            role="img"
            :aria-label="groupName(i)"
            class="relative flex flex-1 cursor-default items-end justify-center gap-0.5 rounded-sm outline-none focus-visible:bg-slate-50"
            :class="active === i ? 'bg-slate-50' : ''"
            data-testid="column-group"
            @pointerenter="active = i"
            @pointerleave="active = null"
            @focus="active = i"
            @blur="active = null"
          >
            <div
              v-for="s in series"
              :key="s.key"
              class="w-full max-w-4 rounded-t"
              :style="{ height: pct(s.values[i] ?? 0), background: s.color }"
            />

            <!-- Tooltip: the day, then every series; beside the day, inside the plot -->
            <div
              v-if="active === i"
              role="status"
              class="pointer-events-none absolute top-0 z-10 rounded-md border border-slate-200 bg-white px-2 py-1 text-xs whitespace-nowrap shadow-sm"
              :class="i < groups.length / 2 ? 'left-full ml-1' : 'right-full mr-1'"
            >
              <p class="mb-0.5 text-slate-500">{{ group.title }}</p>
              <p v-for="s in series" :key="s.key" class="flex items-center gap-1.5">
                <span class="h-0.5 w-3 rounded" :style="{ background: s.color }" aria-hidden="true" />
                <span class="font-figure font-semibold text-slate-900 tabular-nums">{{ format(s.values[i] ?? 0) }}</span>
                <span class="text-slate-500">
                  {{ s.label }}<template v-if="s.counts"> ({{ s.counts[i] ?? 0 }})</template>
                </span>
              </p>
            </div>
          </div>
        </div>

        <!-- X axis -->
        <div class="mt-1 flex h-[15px] text-[10px] leading-[15px] text-slate-500" aria-hidden="true">
          <span v-for="group in groups" :key="group.key" class="flex-1 text-center whitespace-nowrap">{{ group.label }}</span>
        </div>
      </div>
    </div>
  </figure>
</template>
