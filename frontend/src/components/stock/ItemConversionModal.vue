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
import { useOwnItemBalances } from '@/lib/ownItemBalances'
import { defaultStockOutItemId, stockOutItemOptions } from '@/lib/stockOutItems'
import { conversionFigures, exceedsAvailable, gramsByItem, stockNotAvailableMessage } from '@/lib/stockFormulas'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { Item, ItemConversionItemInput, MetalPickerSelection } from '@/types'

/*
|--------------------------------------------------------------------------
| ITEM CONVERSION — the legacy "Item Conversion" dialog (2026-12-26)
|--------------------------------------------------------------------------
| Field for field and in the legacy places (900px): a green Add on the
| right, then **one line per entry**: From Item, To Item, Grams, From Touch,
| Req Touch, Total, Alloy, Action (−); a Total row (Grams, From Touch, Req
| Touch, Total, Alloy); Close left, Save right. Every field is 30px.
|
| No Date-Time, Remarks or Item remarks (the legacy dialog has none): the
| server dates the entry when saved. The request is otherwise unchanged
| (POST /stock-details/item-conversion: source_* = From, target_touch = Req
| Touch).
|
| Rules (the legacy dialog's code):
|  - Both lists hold your Head Stocks items, "GOLD => 414.011", Orders No
|    order. **From starts empty ("Select"), To on GOLD.**
|  - From and To may be the same item (GOLD at 90 → GOLD at 75, 2026-12-26):
|    the item gains the alloy, its purity stays. Only Item Change refuses it.
|  - Total = grams × From Touch ÷ Req Touch, Alloy = Total − grams (shown;
|    the server works them out and keeps the alloy on the conversion).
|  - The first row's touches start empty; an added row starts at From Touch
|    92 (the legacy afterInsert).
|  - "Stock Not Available": no more grams than you hold of the From item,
|    rows added up; lot-picker items (METAL) aren't checked, as there.
|  - From METAL opens the Metal Entry picker; each lot taken becomes a row
|    (its grams, its touch as From Touch, stock_in_id).
|
| Always the signed-in user's own stock (2026-11-13). Saved at once.
|--------------------------------------------------------------------------
*/

const props = defineProps<{ items: Item[]; reloadItems?: () => unknown }>()
const emit = defineEmits<{ close: []; saved: [] }>()

const toast = useToastStore()
const auth = useAuthStore()
const userId = computed(() => auth.user?.user_id ?? null)

const balances = useOwnItemBalances()
const itemOptions = computed(() => stockOutItemOptions(props.items, balances.gramsByItem.value))
const goldId = computed(() => defaultStockOutItemId(props.items, itemOptions.value))

/** Added rows start at From Touch 92 (the legacy afterInsert). */
const ADDED_ROW_TOUCH = 92

function makeRow(sourceTouch: number | null): ItemConversionItemInput {
  return {
    stock_in_id: null,
    source_item_id: null,
    target_item_id: goldId.value,
    source_grams: null,
    source_touch: sourceTouch,
    target_touch: null,
  }
}

const rows = ref<ItemConversionItemInput[]>([makeRow(null)])
const isSaving = ref(false)

// GOLD is only known once the balances load.
watch(goldId, (id) => {
  if (id === null) return
  for (const row of rows.value) {
    if (row.target_item_id === null && row.source_grams === null) row.target_item_id = id
  }
})

function addRow() {
  rows.value.push(makeRow(ADDED_ROW_TOUCH))
}
function removeRow(index: number) {
  rows.value.splice(index, 1)
  if (lotPickerRowIndex.value === index) lotPickerRowIndex.value = null
}

function itemOf(itemId: number | null) {
  return props.items.find((i) => i.item_id === itemId)
}

const lotPickerRowIndex = ref<number | null>(null)
function onSourceItemSelect(row: ItemConversionItemInput, index: number, itemId: number | null) {
  row.source_item_id = itemId
  row.stock_in_id = null
  if (isMetalItem(itemOf(itemId))) lotPickerRowIndex.value = index
}

function handleLotConfirm(selection: MetalPickerSelection[]) {
  const index = lotPickerRowIndex.value
  lotPickerRowIndex.value = null
  const source = index === null ? undefined : rows.value[index]
  if (index === null || !source || selection.length === 0) return
  rows.value.splice(
    index,
    1,
    ...selection.map((lot) => ({
      stock_in_id: lot.id,
      source_item_id: source.source_item_id,
      target_item_id: source.target_item_id,
      source_grams: lot.taken,
      source_touch: lot.touch,
      target_touch: source.target_touch,
    })),
  )
}

function figuresFor(row: ItemConversionItemInput) {
  return conversionFigures(row.source_grams, row.source_touch, row.target_touch)
}
const totals = computed(() => {
  const t = { grams: 0, touch: 0, reqTouch: 0, total: 0, alloy: 0 }
  for (const row of rows.value) {
    t.grams += row.source_grams ?? 0
    t.touch += row.source_touch ?? 0
    t.reqTouch += row.target_touch ?? 0
    const f = figuresFor(row)
    t.total += f?.total ?? 0
    t.alloy += f?.alloy ?? 0
  }
  return t
})

function availabilityError(itemId: number | null): string | null {
  if (itemId === null) return null
  const item = itemOf(itemId)
  if (isMetalItem(item)) return null
  const available = balances.gramsOf(itemId)
  const asked = gramsByItem(rows.value, (r) => r.source_item_id, (r) => r.source_grams).get(itemId) ?? 0
  return exceedsAvailable(available, asked) ? stockNotAvailableMessage(item?.item_name ?? 'This item', available ?? 0) : null
}
function checkAvailable(row: ItemConversionItemInput) {
  if (row.source_grams === null) return
  const message = availabilityError(row.source_item_id)
  if (message) {
    toast.show(message, 'error')
    // Cleared on the next tick: set and cleared in one tick, the box would keep the typed text.
    void nextTick(() => (row.source_grams = null))
  }
}

const num = (v: string | number) => (v === '' ? null : Number(v))

function validate(): string | null {
  for (const [index, row] of rows.value.entries()) {
    const label = `Row ${index + 1}`
    if (row.source_item_id === null) return `${label}: select the From item.`
    if (row.target_item_id === null) return `${label}: select the To item.`
    if (row.source_grams === null || row.source_grams <= 0) return `${label}: grams must be greater than 0.`
    if (row.source_touch === null || row.source_touch < 0 || row.source_touch > 100) return `${label}: From Touch must be between 0 and 100.`
    // Above 0: Total divides by it (the backend refuses 0 too).
    if (row.target_touch === null || row.target_touch <= 0 || row.target_touch > 100) return `${label}: Req Touch must be above 0 and at most 100.`
    const unavailable = availabilityError(row.source_item_id)
    if (unavailable) return unavailable
  }
  return null
}

async function save() {
  if (isSaving.value) return
  if (userId.value === null) {
    toast.show('You must be signed in to record an item conversion.', 'error')
    return
  }
  const error = validate()
  if (error) {
    toast.show(error, 'error')
    return
  }
  isSaving.value = true
  try {
    const result = await stockApi.postItemConversion({ items: rows.value }, userId.value)
    toast.show(`Item conversion recorded — ${result.length} item(s).`, 'success')
    emit('saved')
  } catch (err) {
    if (err instanceof ApiError) {
      toast.show(err.errors ? (Object.values(err.errors)[0]?.[0] ?? err.message) : err.message, 'error')
    } else {
      toast.show('Failed to record item conversion.', 'error')
    }
  } finally {
    isSaving.value = false
  }
}

function fmt(value: number | null | undefined) {
  return value === null || value === undefined || !Number.isFinite(value) ? '' : value.toFixed(3)
}
</script>

<template>
  <BaseModal title="Item Conversion" max-width="max-w-[900px]" @close="emit('close')">
    <div class="flex flex-col" data-dialog="item-conversion">
      <p v-if="balances.loadError.value" class="text-xs text-amber-700">
        Couldn't load your item balances ({{ balances.loadError.value }}), so every item is listed by name.
      </p>

      <div class="mt-[15px] flex justify-end">
        <BaseButton size="legacy" variant="inflow" type="button" class="w-[51px] justify-center" @click="addRow">Add</BaseButton>
      </div>

      <div class="relative mt-[15px] overflow-x-auto">
        <table
          class="legacy-grid w-full min-w-[750px] table-fixed border-collapse text-sm text-slate-900 [&_td+td]:border-l [&_td+td]:border-slate-200 [&_th+th]:border-l [&_th+th]:border-slate-200"
        >
          <colgroup>
            <col class="w-[165px]" />
            <col class="w-[165px]" />
            <col class="w-[100px]" />
            <col class="w-[98px]" />
            <col class="w-[98px]" />
            <col class="w-[80px]" />
            <col class="w-[86px]" />
            <col />
          </colgroup>
          <thead>
            <tr class="h-[39px] bg-slate-100 text-left text-[14px] text-slate-800">
              <th class="px-[6px] font-normal">From Item</th>
              <th class="px-[6px] font-normal">To Item</th>
              <th class="px-[6px] font-normal">Grams</th>
              <th class="px-[6px] font-normal">From Touch</th>
              <th class="px-[6px] font-normal">Req Touch</th>
              <th class="px-[6px] font-normal">Total</th>
              <th class="px-[6px] font-normal">Alloy</th>
              <th class="px-[6px] font-normal">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in rows" :key="index" class="border-b border-slate-300 align-top" data-row="item-conversion">
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseSelect
                    :model-value="row.source_item_id"
                    placeholder="Select"
                    aria-label="From Item"
                    :options="itemOptions"
                    wrap-labels
                    plain-arrows
                    no-clear
                    :panel-min-width="180"
                    @update:model-value="(v) => onSourceItemSelect(row, index, v as number | null)"
                  />
                </div>
                <button
                  v-if="isMetalItem(itemOf(row.source_item_id))"
                  type="button"
                  class="mt-[4px] text-xs font-medium text-gold-700 hover:text-ink-900"
                  @click="lotPickerRowIndex = index"
                >
                  {{ row.stock_in_id ? `Lot #${row.stock_in_id}` : 'Pick lots…' }}
                </button>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseSelect
                    :model-value="row.target_item_id"
                    placeholder="Select"
                    aria-label="To Item"
                    :options="itemOptions"
                    wrap-labels
                    plain-arrows
                    no-clear
                    :panel-min-width="180"
                    @update:model-value="(v) => (row.target_item_id = v as number | null)"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.source_grams === null ? '' : String(row.source_grams)"
                    type="number" step="0.001" aria-label="Grams"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => { row.source_grams = num(v); checkAvailable(row) }"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.source_touch === null ? '' : String(row.source_touch)"
                    type="number" step="0.001" aria-label="From Touch"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => (row.source_touch = num(v))"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.target_touch === null ? '' : String(row.target_touch)"
                    type="number" step="0.001" aria-label="Req Touch"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => (row.target_touch = num(v))"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <output class="legacy-box w-full text-gold-700" aria-label="Total">{{ fmt(figuresFor(row)?.total) }}</output>
              </td>
              <td class="px-[6px] py-[8px]">
                <output class="legacy-box w-full" aria-label="Alloy">{{ fmt(figuresFor(row)?.alloy) }}</output>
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
              <td class="px-[6px] text-right">{{ fmt(totals.reqTouch) }}</td>
              <td class="px-[6px] text-right text-gold-700">{{ fmt(totals.total) }}</td>
              <td class="px-[6px] text-right">{{ fmt(totals.alloy) }}</td>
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
      v-if="lotPickerRowIndex !== null && userId !== null && rows[lotPickerRowIndex]?.source_item_id"
      :item-id="rows[lotPickerRowIndex]!.source_item_id!"
      :user-id="userId"
      :required="rows[lotPickerRowIndex]!.source_grams ?? 0"
      @close="lotPickerRowIndex = null"
      @confirm="handleLotConfirm"
    />
  </BaseModal>
</template>
