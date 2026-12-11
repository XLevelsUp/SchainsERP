<script setup lang="ts">
import { useIsCompact } from '@/lib/density'

withDefaults(defineProps<{ padded?: boolean }>(), { padded: true })

// On a compact page (lib/density.ts) a padded card is p-3 instead of p-6.
const compact = useIsCompact()
</script>

<template>
  <div class="rounded-lg border border-slate-200 bg-white" :class="padded ? (compact ? 'p-3' : 'p-6') : ''">
    <slot />
  </div>
</template>
