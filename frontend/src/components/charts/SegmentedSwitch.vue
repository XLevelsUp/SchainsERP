<script setup lang="ts" generic="T extends string">
import { nextTick, ref } from 'vue'

/*
| A small either / or switch (2026-12-16): Purity | Grams on a pie, Chart |
| Table on a chart card. A radio group, so arrow keys move between choices
| (and the focus goes with the choice).
*/
const props = defineProps<{ options: { value: T; label: string }[]; label: string }>()
const model = defineModel<T>({ required: true })
const buttons = ref<HTMLButtonElement[]>([])

function move(step: 1 | -1) {
  const i = props.options.findIndex((o) => o.value === model.value)
  const n = (i + step + props.options.length) % props.options.length
  const next = props.options[n]
  if (!next) return
  model.value = next.value
  void nextTick(() => buttons.value[n]?.focus())
}
</script>

<template>
  <div
    role="radiogroup"
    :aria-label="label"
    class="inline-flex rounded-md border border-slate-200 bg-slate-50 p-0.5"
    @keydown.right.prevent="move(1)"
    @keydown.down.prevent="move(1)"
    @keydown.left.prevent="move(-1)"
    @keydown.up.prevent="move(-1)"
  >
    <button
      v-for="option in options"
      ref="buttons"
      :key="option.value"
      type="button"
      role="radio"
      :aria-checked="model === option.value"
      :tabindex="model === option.value ? 0 : -1"
      class="rounded px-2 py-0.5 text-xs font-medium focus-visible:ring-2 focus-visible:ring-brand-400 focus-visible:outline-none"
      :class="model === option.value ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800'"
      @click="model = option.value"
    >
      {{ option.label }}
    </button>
  </div>
</template>
