<script setup lang="ts">
import type { Component } from 'vue'
import { RouterLink, type RouteLocationRaw } from 'vue-router'
import { ChevronRight } from 'lucide-vue-next'

/*
| One Dashboard figure (2026-12-16): a label, its headline value and the
| lines under it. `to` adds a link to the report the figure comes from.
*/
withDefaults(
  defineProps<{
    label: string
    icon: Component
    value: string
    /** Colour of the headline value: graphite, or gold for purity. */
    tone?: 'default' | 'gold'
    caption?: string
    to?: RouteLocationRaw
    linkLabel?: string
    testId?: string
  }>(),
  { tone: 'default', caption: undefined, to: undefined, linkLabel: 'Open report', testId: undefined },
)
</script>

<template>
  <section class="flex flex-col rounded-lg border border-slate-200 bg-white p-3" :data-testid="testId">
    <div class="flex items-center justify-between gap-2">
      <h2 class="text-xs font-semibold tracking-wide text-slate-500 uppercase">{{ label }}</h2>
      <component :is="icon" class="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
    </div>
    <p
      class="mt-1.5 font-figure text-2xl leading-tight font-semibold tabular-nums"
      :class="tone === 'gold' ? 'text-gold-700' : 'text-slate-900'"
      data-testid="tile-value"
    >
      {{ value }}
    </p>
    <p v-if="caption" class="text-xs text-slate-500">{{ caption }}</p>
    <div v-if="$slots.default" class="mt-2 flex-1 border-t border-slate-100 pt-2">
      <slot />
    </div>
    <RouterLink
      v-if="to"
      :to="to"
      class="mt-2 inline-flex items-center gap-0.5 self-start text-xs font-medium text-brand-700 hover:text-brand-600 hover:underline"
    >
      {{ linkLabel }}
      <ChevronRight class="h-3.5 w-3.5" aria-hidden="true" />
    </RouterLink>
  </section>
</template>
