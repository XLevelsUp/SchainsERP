<script setup lang="ts">
import { computed, ref } from 'vue'
import { formatShare, slicePath, type PieLayout, type PieSlice } from '@/lib/charts'

/*
| A pie (2026-12-16), drawn from pieLayout(). The host lists the parts beside
| it with their swatches (the legend and the figures), so the pie itself
| prints no labels. Hover or keyboard focus on a slice shows its value,
| name and share; the other slices dim. Slices are parted by a 2px gap in
| the card's white.
*/
const props = withDefaults(
  defineProps<{ layout: PieLayout; format: (value: number) => string; label: string; size?: number }>(),
  { size: 144 },
)

const r = computed(() => props.size / 2)
const active = ref<PieSlice | null>(null)
const tip = ref<{ x: number; y: number } | null>(null)
const root = ref<HTMLElement | null>(null)

function show(slice: PieSlice, event?: PointerEvent | FocusEvent) {
  active.value = slice
  const box = root.value?.getBoundingClientRect()
  if (event && 'clientX' in event && box) {
    tip.value = { x: event.clientX - box.left, y: event.clientY - box.top }
  } else {
    // Keyboard focus: beside the slice's middle.
    const a = (slice.start + slice.end) / 2
    tip.value = { x: r.value + r.value * 0.6 * Math.sin(a), y: r.value - r.value * 0.6 * Math.cos(a) }
  }
}

function hide() {
  active.value = null
  tip.value = null
}

function sliceName(s: PieSlice): string {
  return `${s.label}: ${props.format(s.value)}, ${formatShare(s.share)}`
}
</script>

<template>
  <div ref="root" class="relative shrink-0" :style="{ width: `${size}px`, height: `${size}px` }" @pointerleave="hide">
    <svg
      v-if="layout.total > 0"
      :width="size"
      :height="size"
      :viewBox="`0 0 ${size} ${size}`"
      role="img"
      :aria-label="`${label}: ${layout.slices.map(sliceName).join('; ')}`"
      data-testid="pie"
    >
      <template v-for="slice in layout.slices" :key="slice.key">
        <circle
          v-if="slice.share >= 0.9999"
          :cx="r"
          :cy="r"
          :r="r - 1"
          :fill="slice.color"
          tabindex="0"
          class="outline-none"
          :aria-label="sliceName(slice)"
          @pointermove="show(slice, $event)"
          @focus="show(slice, $event)"
          @blur="hide"
        />
        <path
          v-else
          :d="slicePath(slice.start, slice.end, r)"
          :fill="slice.color"
          stroke="#ffffff"
          stroke-width="2"
          stroke-linejoin="round"
          tabindex="0"
          class="outline-none transition-opacity"
          :class="active && active.key !== slice.key ? 'opacity-40' : ''"
          :aria-label="sliceName(slice)"
          data-testid="pie-slice"
          @pointermove="show(slice, $event)"
          @focus="show(slice, $event)"
          @blur="hide"
        />
      </template>
    </svg>
    <div
      v-else
      class="flex h-full w-full items-center justify-center rounded-full border-8 border-slate-100 text-center text-xs text-slate-500"
      data-testid="pie-empty"
    >
      Nothing above zero
    </div>

    <div
      v-if="active && tip"
      role="status"
      class="pointer-events-none absolute z-10 min-w-28 -translate-x-1/2 -translate-y-[calc(100%+8px)] rounded-md border border-slate-200 bg-white px-2 py-1 text-xs whitespace-nowrap shadow-sm"
      :style="{ left: `${tip.x}px`, top: `${tip.y}px` }"
    >
      <p class="font-figure text-sm font-semibold text-slate-900 tabular-nums">{{ format(active.value) }}</p>
      <p class="flex items-center gap-1 text-slate-500">
        <span class="h-0.5 w-3 rounded" :style="{ background: active.color }" aria-hidden="true" />
        {{ active.label }} · {{ formatShare(active.share) }}
      </p>
    </div>
  </div>
</template>
