<script setup lang="ts">
import { onBeforeUnmount, reactive, ref, watch } from 'vue'
import { ChevronDown, ChevronUp, Columns3, Lock } from 'lucide-vue-next'
import type { TableColumns } from '@/lib/useTableColumns'

/*
| The "Columns" button of a listing table (2026-12-08): tick to show or hide,
| arrows to reorder, Reset for the default. Saved to the signed-in account.
| `label` tells two pickers on one page apart (Stock / Cash).
*/
// iconOnly (2026-12-24): a small icon button, for the legacy Stocks layout's title line.
const props = withDefaults(
  defineProps<{ table: TableColumns; label?: string; align?: 'left' | 'right'; iconOnly?: boolean }>(),
  { label: 'Columns', align: 'right', iconOnly: false },
)

const isOpen = ref(false)
const root = ref<HTMLElement | null>(null)

function onOutside(event: Event) {
  if (!root.value?.contains(event.target as Node)) isOpen.value = false
}
function onKey(event: KeyboardEvent) {
  if (event.key === 'Escape') isOpen.value = false
}

// Placed against the window, not the card around the button: cards that clip
// their overflow would otherwise cut the list off on a short table.
const place = reactive({ top: 'auto', bottom: 'auto', left: '0px', list: '18rem' })
const PANEL_WIDTH = 256
function position() {
  const rect = root.value?.getBoundingClientRect()
  if (!rect) return
  const left = props.align === 'right' ? rect.right - PANEL_WIDTH : rect.left
  place.left = `${Math.max(8, Math.min(left, window.innerWidth - PANEL_WIDTH - 8))}px`
  // Opens upwards when the button sits low in the window.
  const below = window.innerHeight - rect.bottom
  const upwards = below < 360 && rect.top > below
  place.top = upwards ? 'auto' : `${rect.bottom + 4}px`
  place.bottom = upwards ? `${window.innerHeight - rect.top + 4}px` : 'auto'
  // Room for the list, leaving the Reset line on screen.
  place.list = `${Math.max(120, Math.min(288, (upwards ? rect.top : below) - 70))}px`
}

function listen(on: boolean) {
  const method = on ? 'addEventListener' : 'removeEventListener'
  document[method]('pointerdown', onOutside)
  document[method]('keydown', onKey as EventListener)
  // Capture: the page scrolls inside <main>, not the window.
  window[method]('scroll', position, true)
  window[method]('resize', position)
  if (on) position()
}
watch(isOpen, listen)
onBeforeUnmount(() => listen(false))
</script>

<template>
  <div ref="root" class="relative inline-block text-left normal-case print:hidden" data-testid="column-picker">
    <button
      v-if="props.iconOnly"
      type="button"
      class="flex h-[22px] w-[24px] items-center justify-center rounded-[3px] text-slate-500 hover:bg-slate-100 hover:text-ink-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-600"
      aria-haspopup="true"
      :aria-expanded="isOpen"
      :aria-label="props.label"
      :title="props.label"
      @click="isOpen = !isOpen"
    >
      <Columns3 class="h-3.5 w-3.5" aria-hidden="true" />
    </button>
    <button
      v-else
      type="button"
      class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600"
      aria-haspopup="true"
      :aria-expanded="isOpen"
      @click="isOpen = !isOpen"
    >
      <Columns3 class="h-3.5 w-3.5" aria-hidden="true" />
      {{ props.label }}
    </button>

    <div
      v-if="isOpen"
      class="fixed z-40 w-64 rounded-lg border border-slate-200 bg-white py-1 shadow-lg"
      :style="{ top: place.top, bottom: place.bottom, left: place.left }"
      role="group"
      :aria-label="`${props.label}: show, hide and reorder`"
    >
      <ul class="overflow-y-auto" :style="{ maxHeight: place.list }">
        <li v-for="choice in table.choices" :key="choice.key" class="flex items-center gap-1 px-2 hover:bg-slate-50">
          <label class="flex min-w-0 flex-1 items-center gap-2 py-1.5 text-sm font-normal text-slate-700">
            <input
              type="checkbox"
              class="h-3.5 w-3.5 rounded border-slate-300 accent-ink-900"
              :checked="choice.visible"
              :disabled="!choice.canHide"
              @change="table.toggle(choice.key)"
            />
            <span class="truncate">{{ choice.label }}</span>
            <Lock v-if="!choice.canHide" class="h-3 w-3 shrink-0 text-slate-400" aria-label="Always shown" />
          </label>
          <button
            type="button"
            class="rounded p-1 text-slate-500 hover:bg-slate-200 disabled:invisible"
            :disabled="!choice.canMoveUp"
            :aria-label="`Move ${choice.label} earlier`"
            @click="table.move(choice.key, -1)"
          >
            <ChevronUp class="h-3.5 w-3.5" aria-hidden="true" />
          </button>
          <button
            type="button"
            class="rounded p-1 text-slate-500 hover:bg-slate-200 disabled:invisible"
            :disabled="!choice.canMoveDown"
            :aria-label="`Move ${choice.label} later`"
            @click="table.move(choice.key, 1)"
          >
            <ChevronDown class="h-3.5 w-3.5" aria-hidden="true" />
          </button>
        </li>
      </ul>
      <p v-if="table.error" class="border-t border-slate-100 px-3 py-1.5 text-xs text-red-600" role="alert">
        {{ table.error }}
      </p>
      <div class="border-t border-slate-100 px-3 py-1.5">
        <button
          type="button"
          class="text-xs font-medium text-brand-700 hover:underline disabled:cursor-default disabled:text-slate-400 disabled:no-underline"
          :disabled="!table.isCustomised"
          @click="table.reset()"
        >
          Reset to default
        </button>
      </div>
    </div>
  </div>
</template>
