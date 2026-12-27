<script setup lang="ts" generic="T extends object">
import type { DataTableColumn } from '@/types/table'
import { useIsCompact } from '@/lib/density'

/*
| `flush` and `maxHeight` are opt-in: omitting them renders
| exactly what this table has always rendered. `flush` drops the card
| chrome so the table can sit inside a panel that already has a border,
| and `maxHeight` turns the wrapper into its own scroll pane with a
| sticky header — used where two tables sit side by side and each needs
| to page independently.
|
| `size`: `compact` is the default since the brand rollout (2026-12-10):
| about 36px rows, 13px text. `md` (~44px) is the old roomy size; `sm` is
| for dense entry grids.
|
| On a compact page (lib/density.ts, 2026-12-11) the default `compact` size
| tightens further, to about 28px rows, like the legacy screens.
*/
const props = withDefaults(
  defineProps<{
    columns: DataTableColumn<T>[]
    rows: T[]
    emptyMessage?: string
    size?: 'md' | 'compact' | 'sm'
    flush?: boolean
    maxHeight?: string
    /** Optional: extra classes per row (e.g. Cash Management's legacy tints). */
    rowClass?: (row: T) => string
  }>(),
  {
    emptyMessage: undefined,
    size: 'compact',
    flush: false,
    maxHeight: undefined,
    rowClass: undefined,
  },
)

const pageCompact = useIsCompact()
const dense = (): boolean => pageCompact && props.size === 'compact'
</script>

<template>
  <div
    class="overflow-x-auto bg-white"
    :class="[
      flush ? '' : 'rounded-lg border border-slate-200',
      maxHeight ? 'overflow-y-auto' : '',
    ]"
    :style="maxHeight ? { maxHeight } : undefined"
  >
    <table class="min-w-full divide-y divide-slate-200">
      <thead class="bg-slate-50">
        <tr>
          <th
            v-for="column in columns"
            :key="String(column.key)"
            scope="col"
            class="bg-slate-50 text-xs font-semibold tracking-wide text-slate-500 uppercase"
            :class="[
              column.align === 'right' ? 'text-right' : 'text-left',
              size === 'sm' ? 'px-2.5 py-2' : dense() ? 'px-2 py-1.5 whitespace-nowrap' : size === 'compact' ? 'px-3 py-2.5 whitespace-nowrap' : 'px-4 py-3',
              maxHeight ? 'sticky top-0 z-10 shadow-[inset_0_-1px_0_var(--color-slate-200)]' : '',
            ]"
          >
            <!-- Opt-in, e.g. a select-all checkbox; the label otherwise. -->
            <slot :name="`header-${String(column.key)}`" :column="column">{{ column.label }}</slot>
          </th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-200">
        <tr v-if="rows.length === 0">
          <td
            :colspan="columns.length"
            class="text-center text-sm text-slate-500"
            :class="size === 'md' ? 'px-4 py-10' : dense() ? 'px-2.5 py-4' : 'px-2.5 py-8'"
          >
            {{ emptyMessage ?? 'No data yet.' }}
          </td>
        </tr>
        <tr v-for="(row, index) in rows" :key="index" class="hover:bg-slate-50" :class="rowClass?.(row)">
          <td
            v-for="column in columns"
            :key="String(column.key)"
            class="text-slate-700"
            :class="[
              column.align === 'right' ? 'text-right' : '',
              size === 'sm' ? 'px-2.5 py-1.5 text-[13px]' : dense() ? 'px-2 py-1 text-[13px]' : size === 'compact' ? 'px-3 py-2 text-[13px]' : 'px-4 py-3 text-sm',
            ]"
          >
            <slot :name="String(column.key)" :row="row" :value="row[column.key]">
              {{ row[column.key] }}
            </slot>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
