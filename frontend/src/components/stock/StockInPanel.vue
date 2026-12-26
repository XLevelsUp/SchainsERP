<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Plus, Minus } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import { stockLookupsApi } from '@/lib/stockLookupsApi'
import { stockApi } from '@/lib/stockApi'
import { ApiError } from '@/lib/api'
import { nowDateTimeInputValue, toBackendDateTime } from '@/lib/date'
import { useToastStore } from '@/stores/toast'
import type { Item, ItemDescription, StockInItemInput, WastageType } from '@/types'
import { stockOutPurity, stockOutWastage } from '@/lib/stockFormulas'
import FitemEntryModal from '@/components/stock/FitemEntryModal.vue'

/*
|--------------------------------------------------------------------------
| Stock In — inline multi-row entry, not a modal
|--------------------------------------------------------------------------
| Mirrors StockOutPanel.vue exactly (see its comment for the full
| rationale, including the shared-Submit orchestration contract) —
| replaces StockInModal.vue for the "New In" action, same dense table so
| it sits side-by-side with StockOutPanel.
|
| given_by/given_to are reversed from Stock Out, matching the old modal's
| labels ("Given by (worker)" / "Given to (head/admin)"): given_by =
| whichever user is selected in UserPickerPanel (givenBy prop), given_to =
| the logged-in head (headId prop).
|
| Metal is entered here like any other item — one row, operator-typed
| grams, touch from the item's default. There is deliberately no lot
| picker on this panel: MetalPickerModal used to open the moment "Metal"
| was chosen here (moved to Stock Out on request, 2026-09-26), which
| interrupted the operator mid-row. Removed along with the "Pick lots…"
| link that reopened it.
|
| This is Stock In only. Stock Out now opens the picker on selecting
| Metal — do not "tidy up" that to match; the asymmetry is intentional.
|
| An item with "Is Need Fitem Shown" (FITEM…) opens the Fitem IN pop-up
| (FitemEntryModal, direction in; legacy, 2026-12-24), as Stock Out opens
| Fitem OUT: it saves on its own, the row that opened it goes away, and
| closing it unsaved clears the row's item.
|--------------------------------------------------------------------------
*/

const props = defineProps<{
  items: Item[]
  headId: number | null
  givenBy: number | null
  reloadItems?: () => unknown
}>()
const emit = defineEmits<{ saved: []; missingUser: [] }>()

const toast = useToastStore()

const itemOptions = computed(() => props.items.map((i) => ({ value: i.item_id, label: i.item_name })))

// The legacy row's Waste and Description dropdowns (2026-12-24, as NEW OUT).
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
function onWasteSelect(row: StockInItemInput, wasteId: number | null) {
  row.waste_id = wasteId
  const waste = wastageTypes.value.find((w) => w.waste_id === wasteId)
  if (waste) row.waste_total = waste.waste_value
}
function onDescriptionSelect(row: StockInItemInput, description: string | null) {
  row.item_remarks = description ?? ''
}

const rows = ref<StockInItemInput[]>([])
const isSaving = ref(false)
const fieldErrors = ref<Record<string, string>>({})

function makeEmptyRow(): StockInItemInput {
  return {
    item_id: null,
    grams: null,
    touch: 100,
    waste_total: 0,
    waste_id: null,
    remarks: '',
    item_remarks: '',
    added_at: nowDateTimeInputValue(),
  }
}

// Deliberately no user/sign-in gate here (2026-10 request) — see
// StockOutPanel's comment on its own addRow for the full rationale.
function addRow() {
  rows.value.push(makeEmptyRow())
}

function removeRow(index: number) {
  rows.value.splice(index, 1)
  fitemRowIndex.value = null
}

const fitemRowIndex = ref<number | null>(null)
function onItemSelect(row: StockInItemInput, index: number, itemId: number | null) {
  row.item_id = itemId
  const item = props.items.find((i) => i.item_id === itemId)
  if (item) row.touch = item.default_touch
  if (item?.is_need_fitem_shown) fitemRowIndex.value = index
}

// Fitem IN saved on its own: the row that opened it has nothing left to do.
function handleFitemSaved() {
  const index = fitemRowIndex.value
  fitemRowIndex.value = null
  if (index !== null) rows.value.splice(index, 1)
  emit('saved')
}
function handleFitemClose() {
  const row = fitemRowIndex.value === null ? undefined : rows.value[fitemRowIndex.value]
  fitemRowIndex.value = null
  if (row) row.item_id = null
}

function wasteValueFor(row: StockInItemInput): number {
  return stockOutWastage(row.grams, row.waste_total)
}
// (grams + wastage) × touch ÷ 100: the legacy rule, IN as OUT (2026-12-24).
function purityFor(row: StockInItemInput): number {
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
}

function hasRows() {
  return rows.value.length > 0
}

async function submit(): Promise<boolean> {
  if (!validate()) return false
  if (props.headId === null) {
    toast.show('You must be signed in to record a stock in.', 'error')
    return false
  }
  if (props.givenBy === null) {
    emit('missingUser')
    return false
  }

  isSaving.value = true
  try {
    const result = await stockApi.postStockIn(
      {
        given_by: props.givenBy,
        given_to: props.headId,
        items: rows.value.map((row) => ({
          ...row,
          added_at: toBackendDateTime(row.added_at),
        })),
      },
      props.headId,
    )
    toast.show(`Stock in recorded — ${result.length} item(s).`, 'success')
    clear()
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
      toast.show('Failed to record stock in.', 'error')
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
    The legacy NEW IN grid (2026-12-24, legacy columns and lines at 1366 ×
    768), aligned (2026-12-24, asked for): every control is 30px tall and
    each entry has three lines at the same heights in every column (8px
    apart), with thin lines between the columns and under each entry. The
    box scrolls sideways when narrower than the table. Same fields, v-models
    and checks as before: only where they sit changed. Remarks (ours, the
    legacy keeps it hidden) is on line 2 across Grams and Touch. No lot
    picker on IN.
  -->
  <div class="relative overflow-x-auto">
    <table
      class="legacy-grid legacy-bordered w-full min-w-[717px] table-fixed border-collapse text-sm text-slate-900 [&_td+td]:border-l [&_td+td]:border-slate-200 [&_th+th]:border-l [&_th+th]:border-slate-200"
    >
      <colgroup>
        <col class="w-[160px]" />
        <col class="w-[137px]" />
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
                  :reload="reloadItems"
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
          <!-- Line 1 Grams · line 2 Remarks (ours), across Grams and Touch -->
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
                  @update:model-value="(v) => (row.grams = v === '' ? null : Number(v))"
                />
              </div>
              <!-- Holds line 2; the Remarks box itself spans Grams and Touch. -->
              <div class="h-[30px]"></div>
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

    <FitemEntryModal
      v-if="fitemRowIndex !== null && headId !== null"
      :items="items"
      :item-id="rows[fitemRowIndex]!.item_id!"
      :head-id="headId"
      direction="in"
      :user-id="givenBy"
      @close="handleFitemClose"
      @saved="handleFitemSaved"
    />
  </div>
</template>
