<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router'
import { ArrowLeftRight, Package } from 'lucide-vue-next'
import DashboardTile from './DashboardTile.vue'
import DirectionTag from '@/components/ui/DirectionTag.vue'
import { entriesLabel, formatCash, formatGrams } from '@/lib/dashboard'
import type { DashboardToday } from '@/types'

/*
| Today's two tiles (2026-12-16): One Day Action's Stock Report and Cash
| Management Report totals for today, split IN / OUT (on cash, the Receive
| and Pay groups, as One Day Action's Stock Type filter). `to` opens One Day
| Action.
*/
defineProps<{ today: DashboardToday; to?: RouteLocationRaw }>()
</script>

<template>
  <DashboardTile
    label="Today's stock"
    :icon="Package"
    :value="entriesLabel(today.stock.entries)"
    :to="to"
    link-label="One Day Action"
    test-id="tile-today-stock"
  >
    <table class="w-full text-xs">
      <thead>
        <tr class="text-slate-400">
          <th scope="col" class="sr-only">Direction</th>
          <th scope="col" class="pb-0.5 text-right font-medium">Grams</th>
          <th scope="col" class="pb-0.5 text-right font-medium">Purity</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="flow in (['in', 'out'] as const)" :key="flow">
          <th scope="row" class="py-0.5 text-left font-normal">
            <DirectionTag :direction="flow" />
            <span class="ml-1 text-slate-400 tabular-nums">({{ today.stock[flow].entries }})</span>
          </th>
          <td class="py-0.5 text-right font-figure text-[13px] text-slate-900 tabular-nums">
            {{ formatGrams(today.stock[flow].grams) }}
          </td>
          <td class="py-0.5 text-right font-figure text-[13px] text-gold-700 tabular-nums">
            {{ formatGrams(today.stock[flow].purity) }}
          </td>
        </tr>
      </tbody>
    </table>
  </DashboardTile>

  <DashboardTile
    label="Today's cash"
    :icon="ArrowLeftRight"
    :value="entriesLabel(today.cash.entries)"
    :to="to"
    link-label="One Day Action"
    test-id="tile-today-cash"
  >
    <dl class="flex flex-col gap-0.5 text-xs">
      <div class="flex items-center justify-between gap-2">
        <dt>
          <DirectionTag direction="in">Receive</DirectionTag>
          <span class="ml-1 text-slate-400 tabular-nums">({{ today.cash.in.entries }})</span>
        </dt>
        <dd class="font-figure text-[13px] text-slate-900 tabular-nums">{{ formatCash(today.cash.in.amount) }}</dd>
      </div>
      <div class="flex items-center justify-between gap-2">
        <dt>
          <DirectionTag direction="out">Pay</DirectionTag>
          <span class="ml-1 text-slate-400 tabular-nums">({{ today.cash.out.entries }})</span>
        </dt>
        <dd class="font-figure text-[13px] text-slate-900 tabular-nums">{{ formatCash(today.cash.out.amount) }}</dd>
      </div>
    </dl>
  </DashboardTile>
</template>
