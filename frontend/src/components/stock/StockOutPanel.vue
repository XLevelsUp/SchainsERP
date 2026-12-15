<script setup lang="ts">
import { computed, ref } from 'vue'
import { Plus, Minus, Layers } from 'lucide-vue-next'
import BaseCard from '@/components/ui/BaseCard.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import DirectionTag from '@/components/ui/DirectionTag.vue'
import MetalPickerModal from '@/components/stock/MetalPickerModal.vue'
import { stockApi } from '@/lib/stockApi'
import { ApiError } from '@/lib/api'
import { nowDateTimeInputValue, toBackendDateTime } from '@/lib/date'
import { useToastStore } from '@/stores/toast'
import { isMetalItem } from '@/lib/metalItem'
import type { Item, MetalPickerSelection, StockOutItemInput } from '@/types'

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
| waste_id has no picker for the same reason as before (no API to read
| wastage_details from) — waste_total (%) is the real input; waste_value/
| purity shown per row are a client-side preview only, the backend
| derives the authoritative values (StockInventoryService::createStockOut).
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

const itemOptions = computed(() => props.items.map((i) => ({ value: i.item_id, label: i.item_name })))

const rows = ref<StockOutItemInput[]>([])
const isSaving = ref(false)
const fieldErrors = ref<Record<string, string>>({})

function makeEmptyRow(): StockOutItemInput {
  return {
    item_id: null,
    grams: null,
    touch: 100,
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
}

function removeRow(index: number) {
  rows.value.splice(index, 1)
  metalPickerRowIndex.value = null
}

const metalPickerRowIndex = ref<number | null>(null)

function onItemSelect(row: StockOutItemInput, index: number, itemId: number | null) {
  row.item_id = itemId
  const item = props.items.find((i) => i.item_id === itemId)
  if (item) row.touch = item.default_touch
  if (isMetalItem(item)) metalPickerRowIndex.value = index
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
    waste_total: source.waste_total,
    remarks: source.remarks,
    item_remarks: [source.item_remarks, `Lot #${lot.id} (${lot.party_name})`].filter(Boolean).join(' — '),
    added_at: source.added_at,
  }))
  rows.value.splice(index, 1, ...lotRows)
}

function wasteValueFor(row: StockOutItemInput): number {
  return ((row.grams ?? 0) * (row.waste_total ?? 0)) / 100
}
function purityFor(row: StockOutItemInput): number {
  return ((row.grams ?? 0) * (row.touch ?? 0)) / 100 + wasteValueFor(row)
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
  metalPickerRowIndex.value = null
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
  <BaseCard v-if="rows.length > 0" :padded="false">
    <div class="flex items-center justify-between border-b border-slate-200 px-3 py-1">
      <h2 class="text-sm font-semibold text-slate-900">Stock Out</h2>
      <DirectionTag direction="out" variant="pill" />
    </div>

    <div class="overflow-x-auto">
      <table class="w-full min-w-[540px] border-collapse text-sm">
        <thead>
          <tr
            class="border-b border-slate-100 font-figure text-[11px] font-semibold tracking-[0.06em] whitespace-nowrap text-slate-500 uppercase"
          >
            <th class="px-1.5 py-1 text-left">Item</th>
            <th class="px-1.5 py-1 text-right">Grams</th>
            <th class="px-1.5 py-1 text-right">Touch %</th>
            <th class="px-1.5 py-1 text-right">Waste %</th>
            <th class="px-1.5 py-1 text-right">Waste g</th>
            <th class="px-1.5 py-1 text-right">Purity g</th>
            <th class="px-1.5 py-1"><span class="sr-only">Row actions</span></th>
          </tr>
        </thead>
        <!--
          Two lines per entry (2026-12-11, compact Stocks trial): the figures on
          the first, date-time and the two remarks on the second, so the grid
          fits a half-width column without scrolling sideways. Same fields and
          v-models as before; only their placement moved.
        -->
        <tbody>
          <template v-for="(row, index) in rows" :key="index">
          <tr class="align-top" :class="index > 0 ? 'border-t border-slate-200' : ''">
            <td class="min-w-[140px] p-1">
              <BaseSelect
                :model-value="row.item_id"
                size="sm"
                placeholder="Select an item…"
                :options="itemOptions"
                :reload="reloadItems"
                :error="fieldErrors[`${index}.item_id`]"
                @update:model-value="(v) => onItemSelect(row, index, v as number | null)"
              />
              <button
                v-if="isMetalItem(items.find((i) => i.item_id === row.item_id))"
                type="button"
                class="mt-1 flex items-center gap-1 rounded text-xs font-medium text-gold-700 hover:text-ink-900 focus-visible:outline-2 focus-visible:outline-gold-500"
                @click="metalPickerRowIndex = index"
              >
                <Layers class="h-3 w-3" /> Pick lots…
              </button>
            </td>
            <td class="w-[4.75rem] min-w-[4.75rem] p-1">
              <BaseInput
                :model-value="row.grams === null ? '' : String(row.grams)"
                type="number"
                step="0.001"
                size="sm"
                class="no-spin text-right font-figure tabular-nums"
                aria-label="Grams"
                :error="fieldErrors[`${index}.grams`]"
                @update:model-value="(v) => (row.grams = v === '' ? null : Number(v))"
              />
            </td>
            <td class="w-[4.75rem] min-w-[4.75rem] p-1">
              <BaseInput
                :model-value="row.touch === null ? '' : String(row.touch)"
                type="number"
                step="0.001"
                size="sm"
                class="no-spin text-right font-figure tabular-nums"
                aria-label="Touch %"
                :error="fieldErrors[`${index}.touch`]"
                @update:model-value="(v) => (row.touch = v === '' ? null : Number(v))"
              />
            </td>
            <td class="w-[4.75rem] min-w-[4.75rem] p-1">
              <BaseInput
                :model-value="row.waste_total === null ? '' : String(row.waste_total)"
                type="number"
                step="0.001"
                size="sm"
                class="no-spin text-right font-figure tabular-nums"
                aria-label="Waste %"
                @update:model-value="(v) => (row.waste_total = v === '' ? null : Number(v))"
              />
            </td>
            <td class="w-16 p-1 pt-2 text-right font-figure tabular-nums text-slate-600">
              {{ formatNumber(wasteValueFor(row)) }}
            </td>
            <td class="w-16 p-1 pt-2 text-right font-figure font-medium tabular-nums text-gold-700">
              {{ formatNumber(purityFor(row)) }}
            </td>
            <td rowspan="2" class="p-1 pt-1.5">
              <div class="flex flex-col gap-0.5">
                <button
                  type="button"
                  class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-ink-900"
                  aria-label="Add another row"
                  title="Add another row"
                  @click="addRow"
                >
                  <Plus class="h-3.5 w-3.5" />
                </button>
                <button
                  type="button"
                  class="rounded p-1 text-slate-400 hover:bg-outflow-50 hover:text-outflow-700"
                  aria-label="Remove row"
                  title="Remove row"
                  @click="removeRow(index)"
                >
                  <Minus class="h-3.5 w-3.5" />
                </button>
              </div>
            </td>
          </tr>
          <tr>
            <td colspan="6" class="px-1 pb-1.5">
              <div class="grid grid-cols-[12.5rem_minmax(0,1fr)_minmax(0,1fr)] gap-1">
                <BaseInput v-model="row.added_at" type="datetime-local" size="sm" aria-label="Date-time" title="Date-time" />
                <BaseInput v-model="row.remarks" size="sm" placeholder="Remarks…" aria-label="Remarks" />
                <BaseInput v-model="row.item_remarks" size="sm" placeholder="Item remarks…" aria-label="Item remarks" />
              </div>
            </td>
          </tr>
          </template>
        </tbody>
      </table>
    </div>

    <div class="flex items-center gap-5 border-t border-slate-200 bg-slate-50/60 px-3 py-1 text-xs">
      <span class="text-slate-500">
        Grams <span class="ml-1 font-figure text-[13px] font-semibold text-slate-900 tabular-nums">{{ formatNumber(totals.grams) }}</span>
      </span>
      <span class="text-slate-500">
        Purity <span class="ml-1 font-figure text-[13px] font-semibold text-gold-700 tabular-nums">{{ formatNumber(totals.purity) }}</span>
      </span>
      <span class="text-slate-500">
        Wastage <span class="ml-1 font-figure text-[13px] font-semibold text-slate-700 tabular-nums">{{ formatNumber(totals.wastage) }}</span>
      </span>
      <span v-if="isSaving" class="ml-auto text-slate-400 italic">Submitting…</span>
    </div>

    <MetalPickerModal
      v-if="metalPickerRowIndex !== null && headId !== null"
      :item-id="rows[metalPickerRowIndex]!.item_id!"
      :user-id="headId"
      :required="rows[metalPickerRowIndex]!.grams ?? 0"
      @close="metalPickerRowIndex = null"
      @confirm="handleMetalConfirm"
    />
  </BaseCard>
</template>
