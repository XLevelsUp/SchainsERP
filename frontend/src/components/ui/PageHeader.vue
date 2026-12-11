<script setup lang="ts">
import { useIsCompact } from '@/lib/density'

withDefaults(defineProps<{ title: string; description?: string }>(), {
  description: undefined,
})

// Compact page (lib/density.ts): one slim row, the description beside the
// title on wide screens (hidden below xl), and a smaller bottom margin.
const compact = useIsCompact()
</script>

<template>
  <div v-if="compact" class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1">
    <h1 class="text-lg font-semibold text-slate-900">{{ title }}</h1>
    <p v-if="description" class="hidden text-xs text-slate-500 xl:block">{{ description }}</p>
    <div v-if="$slots.actions" class="ml-auto flex items-center gap-2">
      <slot name="actions" />
    </div>
  </div>
  <div v-else class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
    <div>
      <h1 class="text-xl font-semibold text-slate-900">{{ title }}</h1>
      <p v-if="description" class="mt-1 text-sm text-slate-500">{{ description }}</p>
    </div>
    <div v-if="$slots.actions" class="flex items-center gap-3">
      <slot name="actions" />
    </div>
  </div>
</template>
