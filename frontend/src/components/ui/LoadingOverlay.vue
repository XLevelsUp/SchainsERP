<script setup lang="ts">
import { LoaderCircle } from 'lucide-vue-next'

/*
| Wraps a page's results while they reload (Refresh, 2026-12-08). The rows
| stay where they are, dimmed and not clickable, with a "Refreshing…" pill
| that sticks near the top of the screen on long pages. Not loading, it is a
| plain div. Pages keep their own first-load message ("Loading …") for when
| there is nothing to show yet.
*/
withDefaults(defineProps<{ loading?: boolean; label?: string }>(), {
  loading: false,
  label: 'Refreshing…',
})
</script>

<template>
  <div class="relative" :aria-busy="loading || undefined">
    <slot />
    <div
      v-if="loading"
      class="absolute inset-0 z-20 flex cursor-wait justify-center rounded-lg bg-white/60"
      data-testid="loading-overlay"
    >
      <div
        role="status"
        class="sticky top-24 mt-8 inline-flex h-fit items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-xs font-medium text-slate-600 shadow-sm"
      >
        <LoaderCircle class="h-3.5 w-3.5 animate-spin text-brand-600" aria-hidden="true" />
        {{ label }}
      </div>
    </div>
  </div>
</template>
