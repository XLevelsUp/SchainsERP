<script setup lang="ts">
import { computed } from 'vue'
import { figure, netTotals } from '@/lib/consolidated'
import type { ConsolidatedTotals } from '@/types'

// The legacy OUT / TOTAL / IN figures (2026-12-22), below the
// tables. TOTAL = OUT − IN.
const props = defineProps<{ out: ConsolidatedTotals; in: ConsolidatedTotals }>()

const blocks = computed(() => [
  { title: 'OUT', totals: props.out },
  { title: 'TOTAL', totals: netTotals(props.out, props.in) },
  { title: 'IN', totals: props.in },
])
</script>

<template>
  <div class="grid grid-cols-3 gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-center text-[13px]" data-testid="consolidated-totals">
    <div v-for="block in blocks" :key="block.title">
      <p class="text-xs font-semibold text-slate-700">{{ block.title }}</p>
      <p>Grams : <span class="font-figure font-semibold tabular-nums text-emerald-700">{{ figure(block.totals.grams) }}</span></p>
      <p>Purity : <span class="font-figure font-semibold tabular-nums text-gold-700">{{ figure(block.totals.purity) }}</span></p>
      <p>Wastage : <span class="font-figure font-semibold tabular-nums text-red-600">{{ figure(block.totals.wastage) }}</span></p>
    </div>
  </div>
</template>
