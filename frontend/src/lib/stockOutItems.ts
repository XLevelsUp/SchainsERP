import type { Item } from '@/types'

/*
|--------------------------------------------------------------------------
| The NEW OUT row's Item dropdown (legacy, agreed 2026-12-25)
|--------------------------------------------------------------------------
| The legacy Stocks page renders NEW OUT's Item options on the server:
| only the items the head holds a row for (its Head Stocks rows), in the
| items' Orders No order, each read "GOLD => 414.011" (the head's grams,
| no trailing zeros), and every new row starts on GOLD, as if picked.
|
| `gramsByItem` is useItemBalances' map: the head's live Head Stocks rows
| (GET /stock-details/head-stocks lists only users_items_mapping rows).
| Until it loads, or when the signed-in user may not read that head's stock,
| every item is offered by name, so the dropdown is never empty.
| `items` arrive in Orders No order (GET /items), which is kept.
|--------------------------------------------------------------------------
*/

export interface StockOutItemOption {
  value: number
  label: string
}

// 414.011 → "414.011", 1.000 → "1", 0 → "0" (the legacy figure).
export function legacyGrams(value: number): string {
  const rounded = Number(value.toFixed(3))
  return String(rounded === 0 ? 0 : rounded)
}

// "GOLD => 414.011"; the bare name until the grams load. An item without a
// row reads 0, as the legacy lists do. Also the Fitem pop-up's Item list.
export function itemGramsLabel(item: Item, gramsByItem: Map<number, number> | null): string {
  if (!gramsByItem) return item.item_name
  return `${item.item_name} => ${legacyGrams(gramsByItem.get(item.item_id) ?? 0)}`
}

export function stockOutItemOptions(items: Item[], gramsByItem: Map<number, number> | null): StockOutItemOption[] {
  const listed = gramsByItem ? items.filter((i) => gramsByItem.has(i.item_id)) : items
  return listed.map((i) => ({ value: i.item_id, label: itemGramsLabel(i, gramsByItem) }))
}

// GOLD (by name: ids differ between databases), when it's offered.
export function defaultStockOutItemId(items: Item[], options: StockOutItemOption[]): number | null {
  const gold = items.find((i) => i.item_name.trim().toUpperCase() === 'GOLD')
  if (!gold) return null
  return options.some((o) => o.value === gold.item_id) ? gold.item_id : null
}
