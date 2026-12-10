<script setup lang="ts">
// A listed stock row's ID. Stock In / GMS In / Numeric Wastage In entries
// (source 'stock_in', 2026-12-10) are numbered separately from the other
// stock rows, so their id carries a small "Stock In" tag.
import { STOCK_IN_TAG } from '@/lib/stockSource'
import type { StockSource } from '@/types'

defineProps<{ id: number; source?: StockSource }>()
</script>

<template>
  <span class="whitespace-nowrap">
    <span class="font-figure font-medium tabular-nums text-slate-900">{{ id }}</span>
    <span
      v-if="source === 'stock_in'"
      class="ml-1 text-[11px] text-slate-400"
      title="A Stock In / GMS In / Numeric Wastage In entry (its own numbering)"
    >{{ STOCK_IN_TAG }}</span>
  </span>
</template>
