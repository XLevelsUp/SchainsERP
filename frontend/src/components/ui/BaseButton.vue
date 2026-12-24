<script setup lang="ts">
import { computed } from 'vue'
import { useControlSize } from '@/lib/density'
import type { Component } from 'vue'
import { LoaderCircle } from 'lucide-vue-next'

/*
| `ink`, `outflow`/`inflow` and their `-soft` forms are the ledger variants
| (see main.css): ink is the page's one primary action, outflow/inflow are
| direction-coded transaction actions — filled for the main action of a
| direction, soft for the rest. They focus with the gold ring. The original
| three variants are unchanged.
|
| `loading` (2026-12-08, e.g. Refresh while the page reloads) disables the
| button and spins its icon, like BaseSelect's reload icon; a button
| without an icon shows a spinner instead.
*/
const props = withDefaults(
  defineProps<{
    variant?:
      | 'primary'
      | 'secondary'
      | 'ghost'
      | 'ink'
      | 'outflow'
      | 'outflow-soft'
      | 'inflow'
      | 'inflow-soft'
    type?: 'button' | 'submit' | 'reset'
    icon?: Component
    disabled?: boolean
    loading?: boolean
    /**
     * `sm` (2026-12-11): tighter padding. Unset, it follows the page density (lib/density.ts).
     * The legacy sizes (2026-12-24, the Stocks page copied to the legacy layout):
     * `xs` 22px / 12px text (the legacy btn-xs), `xs-tall` 30px / 12px (btn-sm),
     * `legacy` 34px / 14px (the default legacy button).
     */
    size?: 'md' | 'sm' | 'xs' | 'xs-tall' | 'legacy'
  }>(),
  {
    variant: 'primary',
    type: 'button',
    icon: undefined,
    disabled: false,
    loading: false,
    size: undefined,
  },
)

const LEGACY_SIZES: Record<string, string> = {
  xs: 'h-[22px] gap-1 rounded-[3px] px-[5px] text-[12px] leading-none whitespace-nowrap',
  'xs-tall': 'h-[30px] gap-1 rounded-[3px] px-[10px] text-[12px] leading-none whitespace-nowrap',
  legacy: 'h-[34px] gap-1.5 rounded-[3px] px-[12px] text-[14px] leading-none whitespace-nowrap',
}
const legacySize = computed(() => (props.size ? LEGACY_SIZES[props.size] : undefined))

// Own size, else the page's density (lib/density.ts).
const sz = useControlSize(() => (props.size === 'md' || props.size === 'sm' ? props.size : undefined))

const variantClasses: Record<string, string> = {
  primary: 'bg-brand-600 text-white hover:bg-brand-700 focus-visible:outline-brand-600',
  secondary:
    'bg-white text-slate-700 border border-slate-300 hover:bg-slate-50 focus-visible:outline-brand-600',
  ghost: 'text-slate-600 hover:bg-slate-100 focus-visible:outline-brand-600',
  ink: 'bg-ink-900 text-white hover:bg-ink-700 focus-visible:outline-gold-500',
  outflow: 'bg-outflow-600 text-white hover:bg-outflow-700 focus-visible:outline-gold-500',
  'outflow-soft':
    'bg-white text-outflow-700 border border-outflow-200 hover:bg-outflow-50 focus-visible:outline-gold-500',
  inflow: 'bg-inflow-600 text-white hover:bg-inflow-700 focus-visible:outline-gold-500',
  'inflow-soft':
    'bg-white text-inflow-700 border border-inflow-200 hover:bg-inflow-50 focus-visible:outline-gold-500',
}
</script>

<template>
  <button
    :type="type"
    :disabled="disabled || loading"
    :aria-busy="loading || undefined"
    class="inline-flex items-center justify-center font-medium transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
    :class="[
      variantClasses[variant],
      legacySize ?? (sz === 'sm' ? 'gap-1.5 rounded-md px-2.5 py-1 text-[13px]' : 'gap-2 rounded-lg px-4 py-2 text-sm'),
      loading ? 'disabled:cursor-wait' : '',
    ]"
  >
    <component
      :is="icon"
      v-if="icon"
      :class="[legacySize ? 'h-3 w-3' : sz === 'sm' ? 'h-3.5 w-3.5' : 'h-4 w-4', loading ? 'animate-spin' : '']"
      aria-hidden="true"
    />
    <LoaderCircle
      v-else-if="loading"
      class="animate-spin"
      :class="sz === 'sm' ? 'h-3.5 w-3.5' : 'h-4 w-4'"
      aria-hidden="true"
    />
    <slot />
  </button>
</template>
