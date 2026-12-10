<script setup lang="ts">
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'

// "Showing 1–20 of 101 items" with Previous / Next and Show all, under a
// list paged by usePaging (admin/lib/paging.ts).
defineProps<{ total: number; offset: number; rangeTo: number; lastPage: number; noun: string; pageSize: number }>()
const page = defineModel<number>('page', { required: true })
const showAll = defineModel<boolean>('showAll', { required: true })
</script>

<template>
  <div v-if="total" class="mt-3 flex items-center justify-between text-xs text-slate-500">
    <span class="tabular-nums">Showing {{ offset + 1 }}–{{ rangeTo }} of {{ total }} {{ noun }}</span>
    <div class="flex items-center gap-2">
      <button type="button" class="font-medium text-brand-600 hover:text-brand-700" @click="showAll = !showAll">
        {{ showAll ? `Show ${pageSize} a page` : 'Show all' }}
      </button>
      <template v-if="!showAll && lastPage > 1">
        <button
          type="button"
          class="rounded-md p-1 text-slate-500 hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40"
          :disabled="page === 1"
          aria-label="Previous page"
          @click="page--"
        >
          <ChevronLeft class="h-4 w-4" />
        </button>
        <span class="tabular-nums">Page {{ page }} of {{ lastPage }}</span>
        <button
          type="button"
          class="rounded-md p-1 text-slate-500 hover:bg-slate-100 disabled:cursor-not-allowed disabled:opacity-40"
          :disabled="page === lastPage"
          aria-label="Next page"
          @click="page++"
        >
          <ChevronRight class="h-4 w-4" />
        </button>
      </template>
    </div>
  </div>
</template>
