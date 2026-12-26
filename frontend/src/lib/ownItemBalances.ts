import { onMounted, ref } from 'vue'
import { ApiError } from './api'
import { headStocksApi } from './headStocksApi'
import { useAuthStore } from '@/stores/auth'

/*
|--------------------------------------------------------------------------
| A user's available grams per item, for item dropdowns
|--------------------------------------------------------------------------
| The legacy Item Change dropdowns read "GOLD => 0", "STONE => 23.138":
| each item with the grams you hold of it. Item Change and Item Conversion
| only ever move the logged-in user's own stock, so the figure is that
| user's live item total (useOwnItemBalances) — the same GET
| /stock-details/head-stocks the Head Stocks panel shows
| (users_items_mapping.item_grams_total, no as-of filter), so the dropdown
| and the panel can never disagree.
|
| The legacy Purchase Gold dialog reads "METAL => 122.37" the same way, for
| the head the gold goes to (agreed 2026-12-19): useItemBalances(headId).
|
| An item with no mapping row for the user has no balance and reads 0.000,
| as in the legacy screen. If the request fails (or the signed-in user may
| not read that user's stock), hints are left off rather than showing
| zeros that would look like real balances.
|--------------------------------------------------------------------------
*/

function formatGrams(value: number) {
  return value.toLocaleString(undefined, { minimumFractionDigits: 3, maximumFractionDigits: 3 })
}

// "23.138 g" for BaseSelect's option hint; undefined until loaded.
export function itemGramsHint(gramsByItem: Map<number, number> | null, itemId: number): string | undefined {
  if (!gramsByItem) return undefined
  return `${formatGrams(gramsByItem.get(itemId) ?? 0)} g`
}

export function useItemBalances(userId: () => number | null | undefined) {
  const gramsByItem = ref<Map<number, number> | null>(null)
  const loadError = ref('')

  async function load() {
    const id = userId()
    if (id == null) return
    loadError.value = ''
    try {
      const summary = await headStocksApi.get(id)
      gramsByItem.value = new Map(summary.items.map((i) => [Number(i.item_id), Number(i.grams) || 0]))
    } catch (err) {
      gramsByItem.value = null
      loadError.value = err instanceof ApiError ? err.message : 'Failed to load the item balances.'
    }
  }

  onMounted(load)

  function balanceHint(itemId: number): string | undefined {
    return itemGramsHint(gramsByItem.value, itemId)
  }

  // The grams held of an item, for "Stock Not Available" (2026-12-24):
  // 0 for an item without a row, null until the balances have loaded.
  function gramsOf(itemId: number): number | null {
    return gramsByItem.value ? (gramsByItem.value.get(itemId) ?? 0) : null
  }

  // The map itself (item → grams, held items only; null until loaded), for
  // dropdowns that list only the items held (lib/stockOutItems.ts).
  return { load, loadError, balanceHint, gramsOf, gramsByItem }
}

export function useOwnItemBalances() {
  const auth = useAuthStore()
  return useItemBalances(() => auth.user?.user_id)
}
