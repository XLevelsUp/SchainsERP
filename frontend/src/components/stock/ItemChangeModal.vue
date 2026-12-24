<script setup lang="ts">
import { computed, ref } from 'vue'
import { Plus, Trash, Layers, X } from 'lucide-vue-next'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import MetalPickerModal from '@/components/stock/MetalPickerModal.vue'
import { stockApi } from '@/lib/stockApi'
import { ApiError } from '@/lib/api'
import { nowDateTimeInputValue, toBackendDateTime } from '@/lib/date'
import { isMetalItem } from '@/lib/metalItem'
import { exceedsAvailable, gramsByItem, itemChangeTotal, stockNotAvailableMessage } from '@/lib/stockFormulas'
import { useOwnItemBalances } from '@/lib/ownItemBalances'
import { useAuthStore } from '@/stores/auth'
import { useToastStore } from '@/stores/toast'
import type { Item, ItemChangeItemInput, MetalPickerSelection } from '@/types'

/*
|--------------------------------------------------------------------------
| Item Change modal — mirrors ItemChangeRequest.php
|--------------------------------------------------------------------------
| Replaces ItemChangePanel.vue: Item Change is a modal action here, not
| part of the inline add-row/shared-Submit grid used by Stock Out/In, GMS
| In, and Numeric Wastage (see StockManagementView.vue's comment for why
| — this one, Item Conversion, and GMS Out submit standalone instead of
| queuing rows).
|
| Always the logged-in user's own stock (2026-11-13): no user needs to be
| picked in the left panel, and the backend takes the user from the token
| (it refuses anyone else's user_id or lot). Saving moves the gold between
| the two items in your item totals and your overall purity total, and the
| page then refreshes your stock summary. Before, it used the picked user
| and changed *their* stock.
|
| stock_in_id (the source lot) was `required` in ItemChangeRequest with no
| way to obtain one, which used to make every submission fail. Backend
| commit 6747887 relaxed it to `nullable` and taught
| StockOutService::createItemChange to skip the parent-lot draw-down when
| it's absent, so the modal now submits with or without a lot.
|
| It's still worth sending one where we can: with a lot the service
| deducts that lot's balance, completes it at zero, and records real
| OB/CB purity against it; without one those snapshot fields land as 0.
| Selecting a From item therefore opens MetalPickerModal scoped to you
| — createItemChange sets both given_by and given_to to that same user,
| which matches both endpoints' own `where('given_to', ...)` query. Saving
| there replaces the triggering row with one row per lot taken, carrying
| stock_in_id and the lot's touch. Same pattern as GmsOutModal.
|
| One touch (the legacy Item Change, agreed 2026-12-24): Touch, and a
| worked-out Total = grams × touch ÷ 100 with a Total row. Requested touch
| is gone: it's sent equal to Touch and the server takes it from Touch, so
| the gold keeps its purity. From and To the same item marks To and clears
| the grams; grams above what you hold of the From item are refused
| ("Stock Not Available"), as on the legacy screen and the server.
|
| Which endpoint backs the picker depends on the item:
|   Metal      -> /stock-details/available-metals (unchanged)
|   Everything -> /stock-details/available-lots, added in PR #42
| Before that endpoint existed, non-metal rows had no way to obtain a lot
| and always posted stock_in_id: null, losing the draw-down and the OB/CB
| snapshot (PENDING_WORK.md ask #8). Both remain optional — a row with no
| lot still submits, exactly as before.
|--------------------------------------------------------------------------
*/

const props = defineProps<{ items: Item[]; reloadItems?: () => unknown }>()
const emit = defineEmits<{ close: []; saved: [] }>()

const toast = useToastStore()
const auth = useAuthStore()
// Whose stock changes: always the logged-in user's.
const userId = computed(() => auth.user?.user_id ?? null)

// Each item shows your available grams beside it, like the legacy
// "GOLD => 0" dropdowns — display only; nothing here limits the grams.
const balances = useOwnItemBalances()
const itemOptions = computed(() =>
  props.items.map((i) => ({ value: i.item_id, label: i.item_name, hint: balances.balanceHint(i.item_id) })),
)
// The dropdowns' reload button refreshes the balances along with the list.
async function reloadItemOptions() {
  await Promise.all([props.reloadItems?.(), balances.load()])
}

function makeEmptyRow(): ItemChangeItemInput {
  return {
    stock_in_id: null,
    from_item_id: null,
    to_item_id: null,
    grams: null,
    from_touch: 100,
    remarks: '',
    item_remarks: '',
    added_at: nowDateTimeInputValue(),
  }
}

const rows = ref<ItemChangeItemInput[]>([makeEmptyRow()])
const isSaving = ref(false)
const fieldErrors = ref<Record<string, string>>({})

function addRow() {
  rows.value.push(makeEmptyRow())
}
function removeRow(index: number) {
  rows.value.splice(index, 1)
  if (metalPickerRowIndex.value === index) metalPickerRowIndex.value = null
}

const metalPickerRowIndex = ref<number | null>(null)

// Which endpoint the picker should query for a given row. Metal keeps the
// endpoint it has always used; everything else goes to the generic one.
function lotSourceFor(itemId: number | null): 'metal' | 'lots' {
  return isMetalItem(props.items.find((i) => i.item_id === itemId)) ? 'metal' : 'lots'
}

// Opening the picker is the only side effect of choosing a From item —
// from_touch is deliberately left alone so the operator's typed value (or
// the 100 default) still stands, exactly as before.
//
// Auto-opening stays limited to Metal. Non-metal items can now be picked
// too, but via the explicit "Pick lots…" button: a modal that opened itself
// on every item choice would put a step in front of an operator who does
// not need one, and the lot is optional for the submission either way.
function onFromItemSelect(row: ItemChangeItemInput, index: number, itemId: number | null) {
  row.from_item_id = itemId
  // The lot no longer belongs to whatever item was just picked.
  row.stock_in_id = null
  if (isMetalItem(props.items.find((i) => i.item_id === itemId))) metalPickerRowIndex.value = index
}

function handleMetalConfirm(selection: MetalPickerSelection[]) {
  const index = metalPickerRowIndex.value
  metalPickerRowIndex.value = null
  if (index === null) return

  const source = rows.value[index]
  if (!source || selection.length === 0) return

  // One row per lot taken: grams and from_touch come from the lot itself,
  // everything else carries over from the row that opened the picker.
  const lotRows: ItemChangeItemInput[] = selection.map((lot) => ({
    stock_in_id: lot.id,
    from_item_id: source.from_item_id,
    to_item_id: source.to_item_id,
    grams: lot.taken,
    from_touch: lot.touch,
    remarks: source.remarks,
    item_remarks: [source.item_remarks, `Lot #${lot.id} (${lot.party_name})`]
      .filter(Boolean)
      .join(' — '),
    added_at: source.added_at,
  }))
  rows.value.splice(index, 1, ...lotRows)
  checkAvailable(lotRows[0]!)
}

// One touch (the legacy Item Change, agreed 2026-12-24): Total = grams ×
// touch ÷ 100, and the gold enters the new item at the same touch, so
// purity doesn't change. A preview; the server works it out again.
function totalFor(row: ItemChangeItemInput): number {
  return itemChangeTotal(row.grams, row.from_touch)
}
const totals = computed(() => ({
  grams: rows.value.reduce((sum, r) => sum + (r.grams ?? 0), 0),
  touch: rows.value.reduce((sum, r) => sum + (r.from_touch ?? 0), 0),
  total: rows.value.reduce((sum, r) => sum + totalFor(r), 0),
}))

// From = To: the legacy screen marks To red and clears the grams.
function onToItemSelect(row: ItemChangeItemInput, index: number, itemId: number | null) {
  row.to_item_id = itemId
  if (itemId !== null && itemId === row.from_item_id) {
    row.grams = null
    fieldErrors.value[`${index}.to_item_id`] = `Row ${index + 1}: From and To are the same item.`
  } else {
    delete fieldErrors.value[`${index}.to_item_id`]
  }
}

// "Stock Not Available" (legacy): no more grams than you hold of the From
// item, added up over the rows. Refused grams are cleared, as there.
function availabilityError(itemId: number | null): string | null {
  if (itemId === null) return null
  const available = balances.gramsOf(itemId)
  const asked = gramsByItem(rows.value, (r) => r.from_item_id, (r) => r.grams).get(itemId) ?? 0
  if (!exceedsAvailable(available, asked)) return null
  return stockNotAvailableMessage(props.items.find((i) => i.item_id === itemId)?.item_name ?? 'This item', available ?? 0)
}
function checkAvailable(row: ItemChangeItemInput) {
  if (row.grams === null) return
  const message = availabilityError(row.from_item_id)
  if (message) {
    toast.show(message, 'error')
    row.grams = null
  }
}

function validate(): boolean {
  fieldErrors.value = {}

  if (rows.value.length === 0) {
    fieldErrors.value.items = 'Add at least one item.'
  }

  rows.value.forEach((row, index) => {
    if (row.from_item_id === null) fieldErrors.value[`${index}.from_item_id`] = `Row ${index + 1}: select the current item.`
    if (row.to_item_id === null) fieldErrors.value[`${index}.to_item_id`] = `Row ${index + 1}: select the new item.`
    if (row.from_item_id !== null && row.from_item_id === row.to_item_id) {
      fieldErrors.value[`${index}.to_item_id`] = `Row ${index + 1}: new item must differ from current item.`
    }
    if (row.grams === null || row.grams <= 0) {
      fieldErrors.value[`${index}.grams`] = `Row ${index + 1}: grams must be greater than 0.`
    }
    if (row.from_touch === null || row.from_touch < 0 || row.from_touch > 100) {
      fieldErrors.value[`${index}.from_touch`] = `Row ${index + 1}: touch must be between 0 and 100.`
    }
    const unavailable = availabilityError(row.from_item_id)
    if (unavailable && !fieldErrors.value[`${index}.grams`]) fieldErrors.value[`${index}.grams`] = unavailable
  })

  const firstError = Object.values(fieldErrors.value)[0]
  if (firstError) {
    toast.show(firstError, 'error')
    return false
  }
  return true
}

async function handleSubmit() {
  if (userId.value === null) {
    toast.show('You must be signed in to record an item change.', 'error')
    return
  }
  if (!validate()) return

  isSaving.value = true
  try {
    const result = await stockApi.postItemChange(
      {
        items: rows.value.map((row) => ({
          ...row,
          added_at: toBackendDateTime(row.added_at),
        })),
      },
      userId.value,
    )
    toast.show(`Item change recorded — ${result.length} item(s).`, 'success')
    emit('saved')
  } catch (err) {
    if (err instanceof ApiError) {
      if (err.errors) {
        toast.show(Object.values(err.errors)[0]?.[0] ?? err.message, 'error')
      } else {
        toast.show(err.message, 'error')
      }
    } else {
      toast.show('Failed to record item change.', 'error')
    }
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <BaseModal title="Item Change" badge="OUT" badge-class="bg-red-600" max-width="max-w-4xl" @close="emit('close')">
    <p class="text-sm text-slate-600">
      Changes your own stock<span v-if="auth.user">
        (<span class="font-medium text-slate-900">{{ auth.user.name }}</span>)</span>. The user picked on the
      left isn't used.
    </p>
    <p v-if="balances.loadError.value" class="text-xs text-amber-700">
      Couldn't load your item balances ({{ balances.loadError.value }}), so the item lists show no grams.
    </p>

    <form class="flex flex-col gap-6" @submit.prevent="handleSubmit">
      <section>
        <div class="mb-3 flex items-center justify-between">
          <h3 class="text-sm font-semibold text-slate-900">Items</h3>
          <BaseButton variant="secondary" type="button" :icon="Plus" @click="addRow">Add item</BaseButton>
        </div>
        <p v-if="fieldErrors.items" class="mb-2 text-sm text-red-600">{{ fieldErrors.items }}</p>

        <div v-for="(row, index) in rows" :key="index" class="mb-3 rounded-lg border border-slate-200 p-3">
          <div class="grid items-end gap-3 sm:grid-cols-3">
            <BaseInput :id="`added_at_${index}`" v-model="row.added_at" label="Date-Time" type="datetime-local" size="sm" />
            <div>
              <BaseSelect
                :id="`from_item_${index}`"
                :model-value="row.from_item_id"
                label="From item"
                size="sm"
                placeholder="Current item…"
                :options="itemOptions"
                :reload="reloadItems ? reloadItemOptions : undefined"
                :error="fieldErrors[`${index}.from_item_id`]"
                @update:model-value="(v) => onFromItemSelect(row, index, v as number | null)"
              />
              <button
                v-if="row.from_item_id !== null"
                type="button"
                class="mt-1 flex items-center gap-1 text-xs font-medium text-brand-600 hover:text-brand-700"
                @click="metalPickerRowIndex = index"
              >
                <Layers class="h-3 w-3" /> Pick lots…
              </button>
              <span
                v-if="row.stock_in_id !== null"
                class="mt-1 inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-xs text-slate-600"
              >
                Lot #{{ row.stock_in_id }}
                <button
                  type="button"
                  class="text-slate-400 hover:text-red-600"
                  aria-label="Unlink stock lot"
                  @click="row.stock_in_id = null"
                >
                  <X class="h-3 w-3" />
                </button>
              </span>
            </div>
            <BaseSelect
              :id="`to_item_${index}`"
              :model-value="row.to_item_id"
              label="To item"
              size="sm"
              placeholder="New item…"
              :options="itemOptions"
              :reload="reloadItems ? reloadItemOptions : undefined"
              :error="fieldErrors[`${index}.to_item_id`]"
              @update:model-value="(v) => onToItemSelect(row, index, v as number | null)"
            />
          </div>

          <div class="mt-2 grid items-end gap-3 sm:grid-cols-[1fr_1fr_1fr_auto]">
            <BaseInput
              :id="`grams_${index}`"
              :model-value="row.grams === null ? '' : String(row.grams)"
              label="Grams"
              type="number"
              step="0.001"
              size="sm"
              :error="fieldErrors[`${index}.grams`]"
              @update:model-value="(v) => { row.grams = v === '' ? null : Number(v); checkAvailable(row) }"
            />
            <BaseInput
              :id="`from_touch_${index}`"
              :model-value="row.from_touch === null ? '' : String(row.from_touch)"
              label="Touch"
              type="number"
              step="0.001"
              size="sm"
              :error="fieldErrors[`${index}.from_touch`]"
              @update:model-value="(v) => (row.from_touch = v === '' ? null : Number(v))"
            />
            <div class="flex flex-col gap-1">
              <span class="text-xs font-medium text-slate-700">Total</span>
              <span class="rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-right font-figure text-sm tabular-nums text-gold-700">
                {{ totalFor(row).toFixed(3) }}
              </span>
            </div>
            <button
              type="button"
              class="mb-1 justify-self-start rounded-md p-2 text-slate-400 hover:bg-red-50 hover:text-red-600 disabled:cursor-not-allowed disabled:opacity-30"
              aria-label="Remove item"
              :disabled="rows.length === 1"
              @click="removeRow(index)"
            >
              <Trash class="h-4 w-4" />
            </button>
          </div>

          <div class="mt-2 grid gap-3 sm:grid-cols-2">
            <BaseInput
              :id="`remarks_${index}`"
              :model-value="row.remarks"
              label="Remarks"
              size="sm"
              @update:model-value="(v) => (row.remarks = v)"
            />
            <BaseInput
              :id="`item_remarks_${index}`"
              :model-value="row.item_remarks"
              label="Item remarks"
              size="sm"
              @update:model-value="(v) => (row.item_remarks = v)"
            />
          </div>

        </div>

        <!-- The legacy Total row: Grams, Touch, Total. -->
        <div class="flex items-center justify-end gap-5 rounded-md bg-slate-50 px-3 py-1.5 text-xs text-slate-500">
          <span>Total</span>
          <span>Grams <span class="ml-1 font-figure text-[13px] font-semibold text-slate-900 tabular-nums">{{ totals.grams.toFixed(3) }}</span></span>
          <span>Touch <span class="ml-1 font-figure text-[13px] font-semibold text-slate-900 tabular-nums">{{ totals.touch.toFixed(3) }}</span></span>
          <span>Total <span class="ml-1 font-figure text-[13px] font-semibold text-gold-700 tabular-nums">{{ totals.total.toFixed(3) }}</span></span>
        </div>
      </section>

      <div class="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
        <BaseButton variant="secondary" type="button" :disabled="isSaving" @click="emit('close')">Cancel</BaseButton>
        <BaseButton type="submit" :disabled="isSaving">{{ isSaving ? 'Recording…' : 'Record item change' }}</BaseButton>
      </div>
    </form>

    <MetalPickerModal
      v-if="metalPickerRowIndex !== null && userId !== null"
      :item-id="rows[metalPickerRowIndex]!.from_item_id!"
      :user-id="userId"
      :required="rows[metalPickerRowIndex]!.grams ?? 0"
      :source="lotSourceFor(rows[metalPickerRowIndex]!.from_item_id)"
      @close="metalPickerRowIndex = null"
      @confirm="handleMetalConfirm"
    />
  </BaseModal>
</template>
