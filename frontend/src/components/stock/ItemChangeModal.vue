<script setup lang="ts">
import { computed, ref, watch, nextTick } from 'vue'
import { Minus } from 'lucide-vue-next'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import MetalPickerModal from '@/components/stock/MetalPickerModal.vue'
import { stockApi } from '@/lib/stockApi'
import { ApiError } from '@/lib/api'
import { isMetalItem } from '@/lib/metalItem'
import { exceedsAvailable, gramsByItem, itemChangeTotal, stockNotAvailableMessage } from '@/lib/stockFormulas'
import { useOwnItemBalances } from '@/lib/ownItemBalances'
import { defaultStockOutItemId, stockOutItemOptions } from '@/lib/stockOutItems'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { Item, ItemChangeItemInput, MetalPickerSelection } from '@/types'

/*
|--------------------------------------------------------------------------
| ITEM CHANGE — the legacy "Item Change" dialog (2026-12-26)
|--------------------------------------------------------------------------
| Field for field and in the legacy places (900px, read off the live legacy
| dialog): a green Add on the right, then **one line per entry**: From Item,
| To Item, Grams, Touch, Total, Action (−); a Total row (Grams, Touch,
| Total); Close left, Save right. Every field is 30px, as the Stocks grids.
|
| No Date-Time, Remarks or Item remarks (the legacy dialog has none): the
| server dates the entry when it's saved and writes its own remark. The
| request is otherwise unchanged (POST /stock-details/item-change).
|
| Rules (the legacy dialog's code):
|  - Both item lists hold **your Head Stocks items**, "GOLD => 414.011" (your
|    grams), in Orders No order, and **both start on GOLD**. Until your
|    balances load, every item is offered by name.
|  - Touch starts empty; Total = grams × touch ÷ 100 (one touch: req_touch
|    is sent equal to it, so the gold keeps its purity).
|  - From and To the same item: To turns red and typed grams are cleared.
|  - "Stock Not Available": no more grams than you hold of the From item,
|    rows of the same item added up; refused grams are cleared (here and on
|    the server).
|  - Picking METAL (an item that opens the lot picker) as From opens the
|    Metal Entry picker; each lot taken becomes a row with its grams and
|    touch (stock_in_id). Other items carry no lot, as on the legacy screen.
|
| Always the signed-in user's own stock (2026-11-13): the backend takes the
| user from the token. Saved at once; nothing goes through the page's Submit.
|--------------------------------------------------------------------------
*/

const props = defineProps<{ items: Item[]; reloadItems?: () => unknown }>()
const emit = defineEmits<{ close: []; saved: [] }>()

const toast = useToastStore()
const auth = useAuthStore()
// Whose stock changes: always the logged-in user's.
const userId = computed(() => auth.user?.user_id ?? null)

const balances = useOwnItemBalances()
const itemOptions = computed(() => stockOutItemOptions(props.items, balances.gramsByItem.value))
const goldId = computed(() => defaultStockOutItemId(props.items, itemOptions.value))

function makeRow(): ItemChangeItemInput {
  return {
    stock_in_id: null,
    from_item_id: goldId.value,
    to_item_id: goldId.value,
    grams: null,
    from_touch: null,
  }
}

const rows = ref<ItemChangeItemInput[]>([makeRow()])
const isSaving = ref(false)
/**
 * Rows drawn red: To matches From once grams were typed or To was picked
 * (the legacy check). Both start on GOLD without being marked, as there.
 */
const flaggedRows = ref(new Set<ItemChangeItemInput>())
const sameItemRows = computed(() =>
  new Set(
    rows.value.flatMap((r, i) =>
      flaggedRows.value.has(r) && r.from_item_id !== null && r.from_item_id === r.to_item_id ? [i] : [],
    ),
  ),
)

// GOLD is only known once the balances load: rows still on no item take it.
watch(goldId, (id) => {
  if (id === null) return
  for (const row of rows.value) {
    if (row.from_item_id === null && row.grams === null) row.from_item_id = id
    if (row.to_item_id === null && row.grams === null) row.to_item_id = id
  }
})

function addRow() {
  rows.value.push(makeRow())
}
function removeRow(index: number) {
  rows.value.splice(index, 1)
  if (metalPickerRowIndex.value === index) metalPickerRowIndex.value = null
}

function itemOf(itemId: number | null) {
  return props.items.find((i) => i.item_id === itemId)
}

const metalPickerRowIndex = ref<number | null>(null)
function onFromItemSelect(row: ItemChangeItemInput, index: number, itemId: number | null) {
  row.from_item_id = itemId
  // A lot belongs to the item it was drawn from.
  row.stock_in_id = null
  if (isMetalItem(itemOf(itemId))) metalPickerRowIndex.value = index
}
function onToItemSelect(row: ItemChangeItemInput, itemId: number | null) {
  row.to_item_id = itemId
  flaggedRows.value.add(row)
  checkGrams(row)
}

function handleMetalConfirm(selection: MetalPickerSelection[]) {
  const index = metalPickerRowIndex.value
  metalPickerRowIndex.value = null
  const source = index === null ? undefined : rows.value[index]
  if (index === null || !source || selection.length === 0) return
  // One row per lot taken: grams and touch come from the lot.
  const lotRows: ItemChangeItemInput[] = selection.map((lot) => ({
    stock_in_id: lot.id,
    from_item_id: source.from_item_id,
    to_item_id: source.to_item_id,
    grams: lot.taken,
    from_touch: lot.touch,
  }))
  rows.value.splice(index, 1, ...lotRows)
  checkGrams(lotRows[0]!)
}

function totalFor(row: ItemChangeItemInput): number | null {
  if (row.grams === null || row.from_touch === null) return null
  return itemChangeTotal(row.grams, row.from_touch)
}
const totals = computed(() => ({
  grams: rows.value.reduce((sum, r) => sum + (r.grams ?? 0), 0),
  touch: rows.value.reduce((sum, r) => sum + (r.from_touch ?? 0), 0),
  total: rows.value.reduce((sum, r) => sum + (totalFor(r) ?? 0), 0),
}))

function availabilityError(itemId: number | null): string | null {
  if (itemId === null) return null
  const available = balances.gramsOf(itemId)
  const asked = gramsByItem(rows.value, (r) => r.from_item_id, (r) => r.grams).get(itemId) ?? 0
  if (!exceedsAvailable(available, asked)) return null
  return stockNotAvailableMessage(itemOf(itemId)?.item_name ?? 'This item', available ?? 0)
}
// The legacy check on grams and on To: same item clears the grams, then
// "Stock Not Available" clears them too.
function checkGrams(row: ItemChangeItemInput) {
  if (row.grams === null) return
  if (row.from_item_id !== null && row.from_item_id === row.to_item_id) {
    flaggedRows.value.add(row)
    // Cleared on the next tick: set and cleared in one tick, the box would keep the typed text.
    void nextTick(() => (row.grams = null))
    toast.show('From and To are the same item.', 'error')
    return
  }
  const message = availabilityError(row.from_item_id)
  if (message) {
    toast.show(message, 'error')
    // Cleared on the next tick: set and cleared in one tick, the box would keep the typed text.
    void nextTick(() => (row.grams = null))
  }
}

const num = (v: string | number) => (v === '' ? null : Number(v))

function validate(): string | null {
  for (const [index, row] of rows.value.entries()) {
    const label = `Row ${index + 1}`
    if (row.from_item_id === null) return `${label}: select the From item.`
    if (row.to_item_id === null) return `${label}: select the To item.`
    if (row.from_item_id === row.to_item_id) return `${label}: From and To are the same item.`
    if (row.grams === null || row.grams <= 0) return `${label}: grams must be greater than 0.`
    if (row.from_touch === null || row.from_touch < 0 || row.from_touch > 100) return `${label}: touch must be between 0 and 100.`
    const unavailable = availabilityError(row.from_item_id)
    if (unavailable) return unavailable
  }
  return null
}

async function save() {
  if (isSaving.value) return
  if (userId.value === null) {
    toast.show('You must be signed in to record an item change.', 'error')
    return
  }
  const error = validate()
  if (error) {
    toast.show(error, 'error')
    return
  }
  isSaving.value = true
  try {
    const result = await stockApi.postItemChange({ items: rows.value }, userId.value)
    toast.show(`Item change recorded — ${result.length} item(s).`, 'success')
    emit('saved')
  } catch (err) {
    if (err instanceof ApiError) {
      toast.show(err.errors ? (Object.values(err.errors)[0]?.[0] ?? err.message) : err.message, 'error')
    } else {
      toast.show('Failed to record item change.', 'error')
    }
  } finally {
    isSaving.value = false
  }
}

function fmt(value: number | null) {
  return value === null || !Number.isFinite(value) ? '' : value.toFixed(3)
}
</script>

<template>
  <BaseModal title="Item Change" max-width="max-w-[900px]" @close="emit('close')">
    <div class="flex flex-col" data-dialog="item-change">
      <p v-if="balances.loadError.value" class="text-xs text-amber-700">
        Couldn't load your item balances ({{ balances.loadError.value }}), so every item is listed by name.
      </p>

      <div class="mt-[15px] flex justify-end">
        <BaseButton size="legacy" variant="inflow" type="button" class="w-[51px] justify-center" @click="addRow">Add</BaseButton>
      </div>

      <div class="relative mt-[15px] overflow-x-auto">
        <table
          class="legacy-grid w-full min-w-[700px] table-fixed border-collapse text-sm text-slate-900 [&_td+td]:border-l [&_td+td]:border-slate-200 [&_th+th]:border-l [&_th+th]:border-slate-200"
        >
          <colgroup>
            <col class="w-[175px]" />
            <col class="w-[175px]" />
            <col class="w-[160px]" />
            <col class="w-[160px]" />
            <col class="w-[120px]" />
            <col />
          </colgroup>
          <thead>
            <tr class="h-[39px] bg-slate-100 text-left text-[14px] text-slate-800">
              <th class="px-[6px] font-normal">From Item</th>
              <th class="px-[6px] font-normal">To Item</th>
              <th class="px-[6px] font-normal">Grams</th>
              <th class="px-[6px] font-normal">Touch</th>
              <th class="px-[6px] font-normal">Total</th>
              <th class="px-[6px] font-normal">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in rows" :key="index" class="border-b border-slate-300 align-top" data-row="item-change">
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseSelect
                    :model-value="row.from_item_id"
                    placeholder="Select"
                    aria-label="From Item"
                    :options="itemOptions"
                    wrap-labels
                    plain-arrows
                    no-clear
                    :panel-min-width="180"
                    @update:model-value="(v) => onFromItemSelect(row, index, v as number | null)"
                  />
                </div>
                <button
                  v-if="isMetalItem(itemOf(row.from_item_id))"
                  type="button"
                  class="mt-[4px] text-xs font-medium text-gold-700 hover:text-ink-900"
                  @click="metalPickerRowIndex = index"
                >
                  {{ row.stock_in_id ? `Lot #${row.stock_in_id}` : 'Pick lots…' }}
                </button>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30" :class="sameItemRows.has(index) ? 'rounded-md ring-2 ring-red-500' : ''">
                  <BaseSelect
                    :model-value="row.to_item_id"
                    placeholder="Select"
                    aria-label="To Item"
                    :options="itemOptions"
                    wrap-labels
                    plain-arrows
                    no-clear
                    :panel-min-width="180"
                    :aria-invalid="sameItemRows.has(index) ? 'true' : undefined"
                    :title="sameItemRows.has(index) ? 'From and To are the same item' : undefined"
                    @update:model-value="(v) => onToItemSelect(row, v as number | null)"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.grams === null ? '' : String(row.grams)"
                    type="number" step="0.001" aria-label="Grams"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => { row.grams = num(v); checkGrams(row) }"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.from_touch === null ? '' : String(row.from_touch)"
                    type="number" step="0.001" aria-label="Touch"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => (row.from_touch = num(v))"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <output class="legacy-box w-full text-gold-700" aria-label="Total">{{ fmt(totalFor(row)) }}</output>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="flex h-[30px] items-center">
                  <button
                    type="button"
                    class="flex h-[22px] w-[21px] items-center justify-center rounded-[3px] bg-outflow-600 text-white hover:bg-outflow-700 disabled:opacity-40"
                    aria-label="Remove row"
                    title="Remove row"
                    :disabled="rows.length === 1"
                    @click="removeRow(index)"
                  >
                    <Minus class="h-3 w-3" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="h-[37px] bg-slate-100 font-figure text-[13px] tabular-nums text-slate-900">
              <td class="px-[6px] font-sans text-[14px]" colspan="2">Total</td>
              <td class="px-[6px] text-right">{{ fmt(totals.grams) }}</td>
              <td class="px-[6px] text-right">{{ fmt(totals.touch) }}</td>
              <td class="px-[6px] text-right text-gold-700">{{ fmt(totals.total) }}</td>
              <td />
            </tr>
          </tfoot>
        </table>
      </div>

      <div class="mt-[20px] flex items-center justify-between border-t border-slate-200 pt-[15px]">
        <BaseButton variant="secondary" type="button" :disabled="isSaving" @click="emit('close')">Close</BaseButton>
        <BaseButton type="button" :loading="isSaving" :disabled="isSaving" @click="save">Save</BaseButton>
      </div>
    </div>

    <MetalPickerModal
      v-if="metalPickerRowIndex !== null && userId !== null && rows[metalPickerRowIndex]?.from_item_id"
      :item-id="rows[metalPickerRowIndex]!.from_item_id!"
      :user-id="userId"
      :required="rows[metalPickerRowIndex]!.grams ?? 0"
      @close="metalPickerRowIndex = null"
      @confirm="handleMetalConfirm"
    />
  </BaseModal>
</template>
