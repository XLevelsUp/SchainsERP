<script setup lang="ts">
import { ref } from 'vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import SegmentedSwitch from './SegmentedSwitch.vue'

/*
| A chart's card (2026-12-16): its title and unit, controls on the right,
| and a Chart | Table switch when it has a #table slot: every figure the
| chart draws is also readable as plain numbers. A flex column, so a chart
| that can grow (the daily bars) fills a card stretched by its row.
*/
defineProps<{ title: string; subtitle?: string; testId?: string }>()
const slots = defineSlots<{ default(): unknown; table?(): unknown; legend?(): unknown; actions?(): unknown }>()
const view = ref<'chart' | 'table'>('chart')
</script>

<template>
  <BaseCard :data-testid="testId" class="flex flex-col">
    <div class="mb-2 flex flex-wrap items-start justify-between gap-2">
      <div class="min-w-0">
        <h2 class="text-sm font-semibold text-slate-900">{{ title }}</h2>
        <p v-if="subtitle" class="text-xs text-slate-500">{{ subtitle }}</p>
      </div>
      <div class="flex items-center gap-1.5">
        <slot name="actions" />
        <SegmentedSwitch
          v-if="slots.table"
          v-model="view"
          :label="`${title}: chart or table`"
          :options="[
            { value: 'chart', label: 'Chart' },
            { value: 'table', label: 'Table' },
          ]"
        />
      </div>
    </div>
    <div v-if="view === 'chart' && slots.legend" class="mb-2"><slot name="legend" /></div>
    <slot v-if="view === 'chart' || !slots.table" />
    <slot v-else name="table" />
  </BaseCard>
</template>
