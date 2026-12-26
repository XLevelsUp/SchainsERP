<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Plus, Minus, Layers } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import MetalPickerModal from '@/components/stock/MetalPickerModal.vue'
import FitemEntryModal from '@/components/stock/FitemEntryModal.vue'
import { stockLookupsApi } from '@/lib/stockLookupsApi'
import { useItemBalances } from '@/lib/ownItemBalances'
import { defaultStockOutItemId, stockOutItemOptions } from '@/lib/stockOutItems'
import {
  exceedsAvailable,
  gramsByItem,
  stockNotAvailableMessage,
  stockOutPurity,
  stockOutWastage,
} from '@/lib/stockFormulas'
import { stockApi } from '@/lib/stockApi'
import { ApiError } from '@/lib/api'
import { nowDateTimeInputValue, toBackendDateTime } from '@/lib/date'
import { useToastStore } from '@/stores/toast'
import { isMetalItem } from '@/lib/metalItem'
import type { Item, ItemDescription, MetalPickerSelection, StockOutItemInput, WastageType } from '@/types'

/*
|--------------------------------------------------------------------------
| Stock Out — inline multi-row entry, not a modal
|--------------------------------------------------------------------------
| Replaces StockOutModal.vue for the "New Out" action: the legacy screen
| never opens a dialog for this — clicking "NEW OUT" (or a row's own "+")
| appends one more row to a compact grid that lives directly on the page,
| and a single Submit posts every accumulated row in one POST /stock/out
| call (the `items` array already supported multiple rows even in the old
| modal; only the shell/layout changed here, not the payload/validation/
| calculations).
|
| Dense table layout (not label+input blocks) so this sits side-by-side
| with StockInPanel per the legacy screen's two-column OUT|IN layout.
|
| given_by/given_to are NOT per-row fields (unlike the old modal, which
| let you pick any two users) — they come from page-level context here,
| matching CashManagementView's existing Head/User gate pattern:
| given_by = the logged-in head (headId prop), given_to = whichever user
| is selected in UserPickerPanel (givenTo prop). addRow() refuses to add a
| row until both are set.
|
| The legacy NEW OUT row (agreed 2026-12-24):
|  - Waste: a dropdown of wastage_details (GET /wastage-types) that fills
|    waste_total (%), which can still be typed over; waste_id is sent too.
|  - Description: a dropdown (GET /item-descriptions) that fills the item
|    remarks with the description.
|  - Purity = (grams + wastage) × touch ÷ 100 (lib/stockFormulas.ts), a
|    preview: the backend derives the saved values (StockOutService).
|  - "Stock Not Available": the Item dropdown shows the head's grams of
|    each item, and grams above them (added up over the rows of that item)
|    are refused and cleared, as the legacy screen does. The server checks
|    the same on Submit.
|  - An item with "Is Need Fitem Shown" (FITEM…) opens the Fitem OUT
|    pop-up (FitemEntryModal), which saves on its own; the row that opened it
|    goes once it saves, and goes back to no item if it's closed.
|
| Not implemented — no backend contract found for these legacy-screen
| elements, flagging rather than guessing: the "REPLY ID" badge (tied to
| REPLY OUT, which itself has no endpoint yet) and the "Order"/"View"
| per-row buttons.
|
| Selecting the item literally named "Metal" opens MetalPickerModal
| (GET /stock-details/available-metals, API doc #22) scoped to headId —
| that's the *source* of this OUT transaction's stock, matching the
| endpoint's own query (lots previously given TO the user_id you pass).
| Saving there replaces the triggering row with one row per lot taken
| (touch comes from the lot; waste_total/remarks/added_at carry over from
| the row that triggered it). "Pick lots…" reopens it for an
| already-metal row without re-touching the Item dropdown.
|
| No Submit/Clear buttons here — rows just sit here ("stored in session")
| until the page-level shared Submit button (StockManagementView) fires
| every panel with pending rows at once, each still posting to its own
| endpoint separately (not merged into one request). addRow/submit/clear/
| hasRows/totals are exposed for that parent orchestration; submit()
| resolves false (not thrown) for "nothing to do" or a failed request, so
| the parent can tell real successes from no-ops without try/catch.
|--------------------------------------------------------------------------
*/

const props = withDefaults(
  defineProps<{
    items: Item[]
    headId: number | null
    givenTo: number | null
    // Set when givenTo was resolved from RetailerPickerPanel rather than
    // UserPickerPanel — StockOutRequest validates it as a separate,
    // optional field alongside the required given_to, not a substitute for
    // it. null for an ordinary user transaction.
    retailerId?: number | null
    reloadItems?: () => unknown
  }>(),
  { retailerId: null },
)
const emit = defineEmits<{ saved: []; missingUser: [] }>()

const toast = useToastStore()

// The head's grams of each item: the dropdown and "Stock Not Available".
// Legacy list (2026-12-25): only the head's Head Stocks items, Orders No
// order, "GOLD => 414.011"; a new row starts on GOLD (lib/stockOutItems.ts).
const balances = useItemBalances(() => props.headId)
const itemOptions = computed(() => stockOutItemOptions(props.items, balances.gramsByItem.value))
async function reloadItemOptions() {
  await Promise.all([props.reloadItems?.(), balances.load()])
}

const wastageTypes = ref<WastageType[]>([])
const descriptions = ref<ItemDescription[]>([])
const wasteOptions = computed(() => wastageTypes.value.map((w) => ({ value: w.waste_id, label: w.waste_name })))
const descriptionOptions = computed(() => descriptions.value.map((d) => ({ value: d.description, label: d.description })))
onMounted(async () => {
  try {
    ;[wastageTypes.value, descriptions.value] = await Promise.all([
      stockLookupsApi.wastageTypes(),
      stockLookupsApi.itemDescriptions(),
    ])
  } catch {
    toast.show('Failed to load the Waste and Description lists.', 'error')
  }
})

const rows = ref<StockOutItemInput[]>([])
const isSaving = ref(false)
const fieldErrors = ref<Record<string, string>>({})

function makeEmptyRow(): StockOutItemInput {
  return {
    item_id: null,
    grams: null,
    touch: 100,
    waste_id: null,
    waste_total: 0,
    remarks: '',
    item_remarks: '',
    added_at: nowDateTimeInputValue(),
  }
}

// Deliberately no user/retailer/sign-in gate here (2026-10 request) — rows
// can be added and filled in freely; submit() below is the only place any
// of that is checked, so the operator can pick the item/grams/etc. first
// and decide who it's for last, instead of being blocked before they can
// type anything.
function addRow() {
  rows.value.push(makeEmptyRow())
  // The legacy afterInsert sets GOLD and fires its change: same as picking it.
  const goldId = defaultStockOutItemId(props.items, itemOptions.value)
  const index = rows.value.length - 1
  if (goldId !== null) onItemSelect(rows.value[index]!, index, goldId)
}

function removeRow(index: number) {
  rows.value.splice(index, 1)
  metalPickerRowIndex.value = null
  fitemRowIndex.value = null
}
const metalPickerRowIndex = ref<number | null>(null)
const fitemRowIndex = ref<number | null>(null)
function onItemSelect(row: StockOutItemInput, index: number, itemId: number | null) {
  row.item_id = itemId
  const item = props.items.find((i) => i.item_id === itemId)
  if (item) row.touch = item.default_touch
  if (item?.is_need_fitem_shown) {
    fitemRowIndex.value = index
    return
  }
  if (isMetalItem(item)) metalPickerRowIndex.value = index
  checkAvailable(row)
}

// Fitem OUT saved on its own: the row that opened it has nothing left to do.
function handleFitemSaved() {
  const index = fitemRowIndex.value
  fitemRowIndex.value = null
  if (index !== null) rows.value.splice(index, 1)
  void balances.load()
  emit('saved')
}
function handleFitemClose() {
  const row = fitemRowIndex.value === null ? undefined : rows.value[fitemRowIndex.value]
  fitemRowIndex.value = null
  if (row) row.item_id = null
}

function itemName(itemId: number | null) {
  return props.items.find((i) => i.item_id === itemId)?.item_name ?? 'This item'
}

// "Stock Not Available" (legacy): the rows of this row's item may not take
// more than the head holds of it. Refused grams are cleared, as there.
function availabilityError(itemId: number | null): string | null {
  if (itemId === null) return null
  const available = balances.gramsOf(itemId)
  const asked = gramsByItem(rows.value, (r) => r.item_id, (r) => r.grams).get(itemId) ?? 0
  return exceedsAvailable(available, asked) ? stockNotAvailableMessage(itemName(itemId), available ?? 0) : null
}
function checkAvailable(row: StockOutItemInput) {
  if (row.grams === null) return
  const message = availabilityError(row.item_id)
  if (message) {
    toast.show(message, 'error')
    row.grams = null
  }
}
function onGramsInput(row: StockOutItemInput, value: string) {
  row.grams = value === '' ? null : Number(value)
}

function onWasteSelect(row: StockOutItemInput, wasteId: number | null) {
  row.waste_id = wasteId
  const waste = wastageTypes.value.find((w) => w.waste_id === wasteId)
  if (waste) row.waste_total = waste.waste_value
}
function onDescriptionSelect(row: StockOutItemInput, description: string | null) {
  row.item_remarks = description ?? ''
}

function handleMetalConfirm(selection: MetalPickerSelection[]) {
  const index = metalPickerRowIndex.value
  metalPickerRowIndex.value = null
  if (index === null) return

  const source = rows.value[index]
  if (!source || selection.length === 0) return

  const lotRows: StockOutItemInput[] = selection.map((lot) => ({
    item_id: source.item_id,
    grams: lot.taken,
    touch: lot.touch,
    waste_id: source.waste_id,
    waste_total: source.waste_total,
    remarks: source.remarks,
    item_remarks: [source.item_remarks, `Lot #${lot.id} (${lot.party_name})`].filter(Boolean).join(' — '),
    added_at: source.added_at,
  }))
  rows.value.splice(index, 1, ...lotRows)
  checkAvailable(lotRows[0]!)
}
function wasteValueFor(row: StockOutItemInput): number {
  return stockOutWastage(row.grams, row.waste_total)
}
function purityFor(row: StockOutItemInput): number {
  return stockOutPurity(row.grams, row.touch, row.waste_total)
}

const totals = computed(() => {
  let grams = 0
  let purity = 0
  let wastage = 0
  for (const row of rows.value) {
    grams += row.grams ?? 0
    purity += purityFor(row)
    wastage += wasteValueFor(row)
  }
  return { grams, purity, wastage }
})

function formatNumber(value: number) {
  return Number.isFinite(value) ? value.toLocaleString(undefined, { maximumFractionDigits: 3 }) : '0'
}

function validate(): boolean {
  fieldErrors.value = {}
  if (rows.value.length === 0) return false

  rows.value.forEach((row, index) => {
    if (row.item_id === null) fieldErrors.value[`${index}.item_id`] = `Row ${index + 1}: select an item.`
    if (row.grams === null || row.grams <= 0) {
      fieldErrors.value[`${index}.grams`] = `Row ${index + 1}: grams must be greater than 0.`
    }
    if (row.touch === null || row.touch < 0 || row.touch > 100) {
      fieldErrors.value[`${index}.touch`] = `Row ${index + 1}: touch must be between 0 and 100.`
    }
    const unavailable = availabilityError(row.item_id)
    if (unavailable && !fieldErrors.value[`${index}.grams`]) fieldErrors.value[`${index}.grams`] = unavailable
  })

  const firstError = Object.values(fieldErrors.value)[0]
  if (firstError) {
    toast.show(firstError, 'error')
    return false
  }
  return true
}

function clear() {
  rows.value = []
  fieldErrors.value = {}
  metalPickerRowIndex.value = null
  fitemRowIndex.value = null
}

function hasRows() {
  return rows.value.length > 0
}

async function submit(): Promise<boolean> {
  if (!validate()) return false
  // Not signed in is a broken-session case, not a "pick someone" case — a
  // toast still fits it, and it should never actually happen on a page you
  // needed a session to reach.
  if (props.headId === null) {
    toast.show('You must be signed in to record a stock out.', 'error')
    return false
  }
  // No user AND no retailer — StockManagementView shows this as a red
  // border on the Users dropdown rather than a toast, since neither picker
  // lives inside this panel.
  if (props.givenTo === null) {
    emit('missingUser')
    return false
  }

  isSaving.value = true
  try {
    const result = await stockApi.postStockOut(
      {
        given_by: props.headId,
        given_to: props.givenTo,
        retailer_id: props.retailerId,
        items: rows.value.map((row) => ({
          ...row,
          added_at: toBackendDateTime(row.added_at),
        })),
      },
      props.headId,
    )
    toast.show(`Stock out recorded — bill #${result.bill_id}.`, 'success')
    clear()
    void balances.load()
    emit('saved')
    return true
  } catch (err) {
    if (err instanceof ApiError) {
      if (err.errors) {
        toast.show(Object.values(err.errors)[0]?.[0] ?? err.message, 'error')
      } else {
        toast.show(err.message, 'error')
      }
    } else {
      toast.show('Failed to record stock out.', 'error')
    }
    return false
  } finally {
    isSaving.value = false
  }
}

defineExpose({ addRow, submit, clear, hasRows, totals })
</script>

<template>
  <!--
    The legacy NEW OUT grid (2026-12-24, legacy columns and lines at 1366 ×
    768), aligned (2026-12-24, asked for): every control is 30px tall and
    each entry has three lines at the same heights in every column (8px
    apart), with thin lines between the columns and under each entry. The
    box scrolls sideways when narrower than the table. Same fields, v-models
    and checks as before: only where they sit changed. Remarks (ours, the
    legacy keeps it hidden) is on line 2 across Grams and Touch.
  -->
  <div class="relative overflow-x-auto">
    <table
      class="legacy-grid legacy-bordered w-full min-w-[780px] table-fixed border-collapse text-sm text-slate-900 [&_td+td]:border-l [&_td+td]:border-slate-200 [&_th+th]:border-l [&_th+th]:border-slate-200"
    >
      <colgroup>
        <col class="w-[160px]" />
        <col class="w-[200px]" />
        <col class="w-[87px]" />
        <col class="w-[67px]" />
        <col class="w-[104px]" />
        <col class="w-[65px]" />
        <col class="w-[64px]" />
        <col class="w-[33px]" />
      </colgroup>
      <thead>
        <tr class="h-[37px] bg-slate-100 text-left text-[14px] font-normal text-slate-800">
          <th class="px-[6px] font-normal">Date-Time</th>
          <th class="px-[6px] font-normal">Item</th>
          <th class="px-[6px] font-normal">Grams</th>
          <th class="px-[6px] font-normal">Touch</th>
          <th class="px-[6px] font-normal">Waste</th>
          <th class="px-[6px] font-normal">WValue</th>
          <th class="px-[6px] font-normal">Purity</th>
          <th><span class="sr-only">Row actions</span></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(row, index) in rows" :key="index" class="border-b border-slate-300 align-top">
          <!-- Line 1 Date-time · line 2 Order · line 3 View -->
          <td class="px-[6px] py-[8px]">
            <div class="flex flex-col gap-[8px]">
              <div class="legacy-h30 w-full">
                <BaseInput v-model="row.added_at" type="datetime-local" aria-label="Date-time" title="Date-time" />
              </div>
              <div class="legacy-h30 w-full">
                <BaseInput model-value="" placeholder="Order" aria-label="Order" disabled title="Orders isn't built yet." />
              </div>
              <div class="flex h-[30px] items-center">
                <BaseButton size="xs" variant="secondary" class="w-[38px] justify-center" disabled title="Orders isn't built yet.">View</BaseButton>
              </div>
            </div>
          </td>
          <!-- Line 1 Item · line 2 Description · line 3 Item remarks -->
          <td class="px-[6px] py-[8px]">
            <div class="flex flex-col gap-[8px]">
              <div class="legacy-h30 w-full">
                <BaseSelect
                  :model-value="row.item_id"
                  placeholder="Item"
                  aria-label="Item"
                  :options="itemOptions"
                  wrap-labels
                  plain-arrows
                  :panel-min-width="180"
                  :reload="reloadItemOptions"
                  :error="fieldErrors[`${index}.item_id`]"
                  @update:model-value="(v) => onItemSelect(row, index, v as number | null)"
                />
              </div>
              <div class="legacy-h30 w-full">
                <BaseSelect
                  :model-value="descriptionOptions.some((d) => d.value === row.item_remarks) ? row.item_remarks : null"
                  placeholder="Description"
                  aria-label="Description"
                  title="Description: fills Item remarks"
                  :options="descriptionOptions"
                  @update:model-value="(v) => onDescriptionSelect(row, v as string | null)"
                />
              </div>
              <div class="legacy-h30 w-full">
                <BaseInput v-model="row.item_remarks" placeholder="Item remarks" aria-label="Item remarks" title="Item remarks" />
              </div>
            </div>
          </td>
          <!-- Line 1 Grams · line 2 Remarks (ours), across Grams and Touch · line 3 Pick lots -->
          <td class="relative px-[6px] py-[8px]">
            <div class="flex flex-col gap-[8px]">
              <div class="legacy-h30 w-full">
                <BaseInput
                  :model-value="row.grams === null ? '' : String(row.grams)"
                  type="number"
                  step="0.001"
                  class="no-spin text-right font-figure tabular-nums"
                  aria-label="Grams"
                  :error="fieldErrors[`${index}.grams`]"
                  @update:model-value="(v) => { onGramsInput(row, String(v)); checkAvailable(row) }"
                />
              </div>
              <!-- Holds line 2; the Remarks box itself spans Grams and Touch. -->
              <div class="h-[30px]"></div>
              <div class="flex h-[30px] items-center">
                <button
                  v-if="isMetalItem(items.find((i) => i.item_id === row.item_id))"
                  type="button"
                  class="flex items-center gap-1 rounded text-xs font-medium text-gold-700 hover:text-ink-900 focus-visible:outline-2 focus-visible:outline-gold-500"
                  @click="metalPickerRowIndex = index"
                >
                  <Layers class="h-3 w-3" /> Pick lots…
                </button>
              </div>
            </div>
            <div class="legacy-h30 absolute top-[46px] left-[6px] z-[1] w-[142px]">
              <BaseInput v-model="row.remarks" placeholder="Remarks" aria-label="Remarks" />
            </div>
          </td>
          <td class="px-[6px] py-[8px]">
            <div class="legacy-h30 w-full">
              <BaseInput
                :model-value="row.touch === null ? '' : String(row.touch)"
                type="number"
                step="0.001"
                class="no-spin text-right font-figure tabular-nums"
                aria-label="Touch %"
                :error="fieldErrors[`${index}.touch`]"
                @update:model-value="(v) => (row.touch = v === '' ? null : Number(v))"
              />
            </div>
          </td>
          <!-- Line 1 Waste · line 2 Waste % -->
          <td class="px-[6px] py-[8px]">
            <div class="flex flex-col gap-[8px]">
              <div class="legacy-h30 w-full">
                <BaseSelect
                  :model-value="row.waste_id"
                  placeholder="Waste"
                  aria-label="Waste"
                  title="Waste: fills Waste %"
                  :options="wasteOptions"
                  @update:model-value="(v) => onWasteSelect(row, v as number | null)"
                />
              </div>
              <div class="legacy-h30 w-full">
                <BaseInput
                  :model-value="row.waste_total === null ? '' : String(row.waste_total)"
                  type="number"
                  step="0.001"
                  class="no-spin text-right font-figure tabular-nums"
                  placeholder="Waste %"
                  aria-label="Waste %"
                  title="Waste %"
                  @update:model-value="(v) => (row.waste_total = v === '' ? null : Number(v))"
                />
              </div>
            </div>
          </td>
          <!-- WValue and Purity: worked out, shown in boxes the same height. -->
          <td class="px-[6px] py-[8px]">
            <output class="legacy-box w-full" aria-label="Waste g">{{ formatNumber(wasteValueFor(row)) }}</output>
          </td>
          <td class="px-[6px] py-[8px]">
            <output class="legacy-box w-full text-gold-700" aria-label="Purity g">{{ formatNumber(purityFor(row)) }}</output>
          </td>
          <!-- − on line 1, + on line 2. -->
          <td class="py-[8px]">
            <div class="flex flex-col items-center gap-[8px]">
              <div class="flex h-[30px] items-center">
                <button
                  type="button"
                  class="flex h-[22px] w-[21px] items-center justify-center rounded-[3px] bg-outflow-600 text-white hover:bg-outflow-700"
                  aria-label="Remove row"
                  title="Remove row"
                  @click="removeRow(index)"
                >
                  <Minus class="h-3 w-3" />
                </button>
              </div>
              <div class="flex h-[30px] items-center">
                <button
                  type="button"
                  class="flex h-[22px] w-[21px] items-center justify-center rounded-[3px] bg-inflow-600 text-white hover:bg-inflow-700"
                  aria-label="Add another row"
                  title="Add another row"
                  @click="addRow"
                >
                  <Plus class="h-3 w-3" />
                </button>
              </div>
            </div>
          </td>
        </tr>
      </tbody>
    </table>

    <MetalPickerModal
      v-if="metalPickerRowIndex !== null && headId !== null"
      :item-id="rows[metalPickerRowIndex]!.item_id!"
      :user-id="headId"
      :required="rows[metalPickerRowIndex]!.grams ?? 0"
      @close="metalPickerRowIndex = null"
      @confirm="handleMetalConfirm"
    />

    <FitemEntryModal
      v-if="fitemRowIndex !== null && headId !== null"
      :items="items"
      :item-id="rows[fitemRowIndex]!.item_id!"
      :head-id="headId"
      :user-id="givenTo"
      @close="handleFitemClose"
      @saved="handleFitemSaved"
    />
  </div>
</template>
