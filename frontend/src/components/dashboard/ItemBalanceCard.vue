<script setup lang="ts">
import { Gem } from 'lucide-vue-next'
import BaseCard from '@/components/ui/BaseCard.vue'
import { formatGrams } from '@/lib/dashboard'
import type { DashboardBalance } from '@/types'

/*
| Gold by item (2026-12-16): the Stocks page's Head Stocks rows (live), in
| Orders No order, with their totals. A balance card, so no Columns button.
*/
defineProps<{ balance: DashboardBalance }>()
</script>

<template>
  <BaseCard data-testid="dashboard-items">
    <div class="mb-2 flex items-center gap-2">
      <Gem class="h-4 w-4 text-slate-400" aria-hidden="true" />
      <h2 class="text-sm font-semibold text-slate-900">Gold by item</h2>
    </div>

    <p v-if="balance.items.length === 0" class="py-4 text-center text-sm text-slate-500">No items yet.</p>

    <table v-else class="w-full text-[13px]">
      <thead>
        <tr class="border-b border-slate-200 text-xs text-slate-500">
          <th scope="col" class="py-1 text-left font-semibold">Item</th>
          <th scope="col" class="py-1 text-right font-semibold">Grams</th>
          <th scope="col" class="py-1 text-right font-semibold">Purity</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-100">
        <tr v-for="item in balance.items" :key="item.item_id">
          <td class="py-1 text-slate-700">{{ item.item_name }}</td>
          <td class="py-1 text-right font-figure text-slate-900 tabular-nums">{{ formatGrams(item.grams) }}</td>
          <td class="py-1 text-right font-figure text-gold-700 tabular-nums">{{ formatGrams(item.purity) }}</td>
        </tr>
      </tbody>
      <tfoot>
        <tr class="border-t border-slate-200 font-semibold">
          <th scope="row" class="py-1 text-left text-xs text-slate-500 uppercase">Total</th>
          <td class="py-1 text-right font-figure text-slate-900 tabular-nums">{{ formatGrams(balance.totals.grams) }}</td>
          <td class="py-1 text-right font-figure text-gold-700 tabular-nums">{{ formatGrams(balance.totals.purity) }}</td>
        </tr>
      </tfoot>
    </table>
  </BaseCard>
</template>
