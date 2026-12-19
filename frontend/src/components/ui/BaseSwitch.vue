<script setup lang="ts">
import { computed, useId } from 'vue'
import { useControlSize, useIsCompact } from '@/lib/density'

/*
| A Yes / No switch (2026-12-19), drawn like the legacy dialogs' switch:
| "Yes" lit on the left when on, "No" on the right when off. First used for
| Purchase Gold's "Amount Given To Purchaser". A button with role="switch",
| so Space / Enter toggle it and screen readers read it as on / off.
*/
const props = withDefaults(
  defineProps<{
    label?: string
    id?: string
    onLabel?: string
    offLabel?: string
    disabled?: boolean
    size?: 'md' | 'sm'
  }>(),
  {
    label: undefined,
    id: undefined,
    onLabel: 'Yes',
    offLabel: 'No',
    disabled: false,
    size: undefined,
  },
)

const model = defineModel<boolean>({ required: true })

const sz = useControlSize(() => props.size)
const compact = useIsCompact()
const autoId = useId()
const switchId = computed(() => props.id ?? autoId)
const labelId = computed(() => `${switchId.value}-label`)
</script>

<template>
  <div class="flex flex-col items-start" :class="sz === 'sm' ? 'gap-1' : 'gap-1.5'">
    <label
      v-if="label"
      :id="labelId"
      :for="switchId"
      class="font-medium text-slate-700"
      :class="compact ? 'text-xs' : 'text-sm'"
    >
      {{ label }}
    </label>
    <button
      :id="switchId"
      type="button"
      role="switch"
      :aria-checked="model"
      :aria-labelledby="label ? labelId : undefined"
      :disabled="disabled"
      class="relative grid w-32 grid-cols-2 overflow-hidden rounded-lg border border-slate-300 bg-white text-sm font-medium focus-visible:ring-2 focus-visible:ring-brand-600/20 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60"
      :class="sz === 'sm' ? 'h-8' : 'h-9'"
      @click="model = !model"
    >
      <span
        class="flex items-center justify-center"
        :class="model ? 'bg-sky-600 text-white' : ''"
        aria-hidden="true"
      >
        {{ model ? onLabel : '' }}
      </span>
      <span
        class="flex items-center justify-center"
        :class="model ? '' : 'bg-slate-200 text-slate-700'"
        aria-hidden="true"
      >
        {{ model ? '' : offLabel }}
      </span>
      <span class="sr-only">{{ model ? onLabel : offLabel }}</span>
    </button>
  </div>
</template>
