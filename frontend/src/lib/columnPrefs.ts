/*
| Which columns of a listing table show, and in what order (2026-12-08).
| Pure rules, shared by every table; the saved setup comes from
| lib/columnPrefsStore.ts.
|
|  - `locked`  can't be hidden (the table's identity column), but can move.
|  - `pinned`  can't be hidden or moved: 'start' (S.No., Select) or
|              'end' (the action buttons).
|  - Only hidden columns are saved, so a column added to a screen later
|    shows by default, next to the column it follows in the code.
|  - `startsHidden` (2026-12-22): hidden by default. For such a column the
|    saved `hidden` list records the opposite, that the user switched it
|    ON, so the stored shape (and the backend) stays as it is.
*/

export interface ColumnDef {
  key: PropertyKey
  label: string
  locked?: boolean
  pinned?: 'start' | 'end'
  startsHidden?: boolean
}

export interface ColumnPreference {
  hidden: string[]
  order: string[]
}

export const DEFAULT_PREFERENCE: ColumnPreference = { hidden: [], order: [] }

const keyOf = (column: ColumnDef) => String(column.key)

/** `keys` in the saved order; keys the save doesn't know keep their place. */
export function orderKeys(keys: string[], saved: string[]): string[] {
  const result = saved.filter((key) => keys.includes(key))
  keys.forEach((key, index) => {
    if (result.includes(key)) return
    // After the nearest column that precedes it by default.
    const previous = keys.slice(0, index).reverse().find((k) => result.includes(k))
    result.splice(previous === undefined ? 0 : result.indexOf(previous) + 1, 0, key)
  })
  return result
}

/** Every column of the table, hidden ones included, in display order. */
export function orderColumns<C extends ColumnDef>(columns: C[], preference: ColumnPreference): C[] {
  const byKey = new Map(columns.map((c) => [keyOf(c), c]))
  const ordered = orderKeys(columns.map(keyOf), preference.order).map((key) => byKey.get(key)!)
  return [
    ...columns.filter((c) => c.pinned === 'start'),
    ...ordered.filter((c) => !c.pinned),
    ...columns.filter((c) => c.pinned === 'end'),
  ]
}

export function canHide(column: ColumnDef): boolean {
  return !column.locked && !column.pinned
}

export function isShown(column: ColumnDef, preference: ColumnPreference): boolean {
  if (!canHide(column)) return true
  const listed = preference.hidden.includes(keyOf(column))
  return column.startsHidden ? listed : !listed
}

export function visibleColumns<C extends ColumnDef>(columns: C[], preference: ColumnPreference): C[] {
  return orderColumns(columns, preference).filter((c) => isShown(c, preference))
}

/** The shown keys in order, or null while the table is as it comes. */
export function customKeys(columns: ColumnDef[], preference: ColumnPreference): string[] | null {
  const shown = visibleColumns(columns, preference).map(keyOf)
  const standard = visibleColumns(columns, DEFAULT_PREFERENCE).map(keyOf)
  return shown.join() === standard.join() ? null : shown
}

export function toggleColumn(preference: ColumnPreference, key: string): ColumnPreference {
  const hidden = preference.hidden.includes(key)
    ? preference.hidden.filter((k) => k !== key)
    : [...preference.hidden, key]
  return { hidden, order: preference.order }
}

/** One step left (-1) or right (1) among the columns that can move. */
export function moveColumn(
  columns: ColumnDef[],
  preference: ColumnPreference,
  key: string,
  step: -1 | 1,
): ColumnPreference {
  const movable = orderColumns(columns, preference).filter((c) => !c.pinned).map(keyOf)
  const from = movable.indexOf(key)
  const to = from + step
  if (from < 0 || to < 0 || to >= movable.length) return preference
  ;[movable[from], movable[to]] = [movable[to]!, movable[from]!]
  // Columns this screen isn't showing right now (e.g. Per(%) before a role
  // is picked) keep their saved place.
  const absent = preference.order.filter((k) => !movable.includes(k))
  const order = absent.length ? orderKeys([...preference.order, ...movable], movable) : movable
  return { hidden: preference.hidden, order: [...new Set(order)] }
}

/**
 * The fields of an export or print that follow the shown columns. Each field
 * names the screen column it belongs to (`col`); one column may carry
 * several fields (Given By → Given To). `keys` null = the table is as it
 * comes, so the file is the full, usual one.
 */
export function arrangeFields<F extends { col: string }>(fields: F[], keys: string[] | null | undefined): F[] {
  if (!keys) return fields
  const arranged = keys.flatMap((key) => fields.filter((f) => f.col === key))
  return arranged.length ? arranged : fields
}

/** The server CSVs' `columns` parameter: record fields for the shown columns. */
export function recordFields(
  keys: string[] | null | undefined,
  fieldsByColumn: Record<string, string[]> = {},
): string | undefined {
  if (!keys) return undefined
  return keys.flatMap((key) => fieldsByColumn[key] ?? [key]).join(',')
}

/**
 * The cells of a Total row under reorderable columns: the columns before the
 * first one carrying a total are merged into the "Total" label cell. When a
 * total column comes first, that cell carries both (`label` on it).
 */
export function totalRow(columns: ColumnDef[], withTotal: string[]): { key: string; span: number; label: boolean }[] {
  const keys = columns.map(keyOf)
  const first = keys.findIndex((key) => withTotal.includes(key))
  const leading = first < 0 ? keys.length : first
  const rest = keys.slice(leading).map((key, index) => ({ key, span: 1, label: leading === 0 && index === 0 }))
  return leading ? [{ key: '', span: leading, label: true }, ...rest] : rest
}
