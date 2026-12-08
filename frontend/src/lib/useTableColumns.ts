import { computed, reactive, toValue, type MaybeRefOrGetter } from 'vue'
import { useRoute } from 'vue-router'
import {
  canHide,
  customKeys,
  DEFAULT_PREFERENCE,
  isShown,
  moveColumn,
  orderColumns,
  toggleColumn,
  visibleColumns,
  type ColumnDef,
} from './columnPrefs'
import { columnPrefsStore } from './columnPrefsStore'

/**
 * One listing table's columns for the signed-in account (2026-12-08). A page
 * declares its columns and a table key, renders `columns`, and puts
 * <ColumnPicker :table="…" /> near the table; exports use `customKeys`.
 *
 * The realm (app or admin console) comes from the route, so a screen shared
 * by both saves to whoever is looking at it.
 */
export function useTableColumns<C extends ColumnDef>(tableKey: string, defs: MaybeRefOrGetter<C[]>) {
  // No router in a component test: the app's realm.
  const route = useRoute()
  const store = columnPrefsStore(route?.meta.realm === 'admin' ? 'admin' : 'app')
  void store.load()

  const preference = computed(() => store.get(tableKey) ?? DEFAULT_PREFERENCE)

  return reactive({
    /** What the table renders. */
    columns: computed(() => visibleColumns(toValue(defs), preference.value)),
    /** What the picker lists. */
    choices: computed(() => {
      const ordered = orderColumns(toValue(defs), preference.value)
      const movable = ordered.filter((c) => !c.pinned)
      return ordered.map((column) => ({
        key: String(column.key),
        label: column.label || 'Actions',
        visible: isShown(column, preference.value),
        canHide: canHide(column),
        canMoveUp: !column.pinned && movable.indexOf(column) > 0,
        canMoveDown: !column.pinned && movable.indexOf(column) < movable.length - 1,
      }))
    }),
    /** Shown keys in order, or null while the table is as it comes. */
    customKeys: computed(() => customKeys(toValue(defs), preference.value)),
    isCustomised: computed(() => store.get(tableKey) !== undefined),
    error: computed(() => store.error()),
    toggle: (key: string) => store.save(tableKey, toggleColumn(preference.value, key)),
    move: (key: string, step: -1 | 1) =>
      store.save(tableKey, moveColumn(toValue(defs), preference.value, key, step)),
    reset: () => store.reset(tableKey),
  })
}

export type TableColumns = Pick<
  ReturnType<typeof useTableColumns>,
  'choices' | 'isCustomised' | 'error' | 'toggle' | 'move' | 'reset'
>

/** The whole handle, for a component that renders a page's table. */
export type TableColumnsOf<C extends ColumnDef> = ReturnType<typeof useTableColumns<C>>
