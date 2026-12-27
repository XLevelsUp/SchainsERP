<script setup lang="ts">
import { computed, ref, watch, nextTick } from 'vue'
import { Minus } from 'lucide-vue-next'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import MetalPickerModal from '@/components/stock/MetalPickerModal.vue'
import { stockApi } from '@/lib/stockApi'
import { customerTouchMappingsApi } from '@/lib/customerTouchMappingsApi'
import { stockUserLabel } from '@/lib/stockUserLabel'
import { useItemBalances } from '@/lib/ownItemBalances'
import { exceedsAvailable, gramsByItem, stockNotAvailableMessage } from '@/lib/stockFormulas'
import { GMS_NEW_ROW_TOUCH, gmsMtouchWastage, gmsTotal, gmsTotals } from '@/lib/gmsEntry'
import { isMetalItem } from '@/lib/metalItem'
import { stockOutItemOptions } from '@/lib/stockOutItems'
import { ApiError } from '@/lib/api'
import { useToastStore } from '@/stores/toast'
import type { CustomerTouchUserMapping, GmsOutItemInput, Item, MetalPickerSelection, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| GMS OUT / GMS IN — the legacy "Create new Gms Entry" dialog (2026-12-24)
|--------------------------------------------------------------------------
| Field for field and in the legacy places (read off the live legacy
| dialog at 1366 × 768, 900px wide): Users (390) and Customer Touch (250),
| a green Add on the right, then one row per item: Item ("GOLD => 0", the
| head's grams), Grams, Stone, Wastage (%), Hallmark, MTouch, MTouch
| Wastage, Total, and −; a Total row; Close left, Save right. Every field
| is 30px, as the Stocks grids (2026-12-24), not the legacy 34 / 26 mix.
|
| Rules (lib/gmsEntry.ts, from the legacy dialog's code): picking an item
| sets Hallmark and MTouch to its touch; a new row starts at 92 / 92, with
| grams, stone and wastage 0; MTouch Wastage and Total are worked out. On
| OUT, grams above what the head holds are refused ("Stock Not Available",
| here and on the server) and METAL opens the lot picker; IN has neither.
|
| Users (agreed 2026-12-24): the dialog opens with or without a user picked
| on the page and starts on the page's user; picking one here picks it on
| the page too (v-model:user-id). Customer Touch lists that user's customer
| touches and is not saved (the legacy dialog's code does nothing with it;
| what its server does is unknown). No Date-Time, Remarks, Item remarks or
| Thread (agreed): the entry is dated when saved, Thread is sent as 0.
| Saved at once: POST /stock-details/gms-out | gms-in (the legacy dialog
| posts its own form too; nothing goes through the page's Submit).
|--------------------------------------------------------------------------
*/

interface GmsRow {
  item_id: number | null
  grams: number | null
  stone: number | null
  wastage: number | null
  hall_mark: number | null
  mtouch: number | null
}

const props = withDefaults(
  defineProps<{
    items: Item[]
    headId: number
    /** The Stocks page's users (mapped to the signed-in user). */
    users: UserDetailListItem[]
    direction?: 'out' | 'in'
    reloadItems?: () => unknown
  }>(),
  { direction: 'out', reloadItems: undefined },
)
const emit = defineEmits<{ close: []; saved: [] }>()
/** The page's user: picking one here picks it on the page too. */
const userId = defineModel<number | null>('userId', { default: null })

const toast = useToastStore()
const isIn = computed(() => props.direction === 'in')
const balances = useItemBalances(() => props.headId)

// The legacy list (OUT and IN alike): the head's Head Stocks items, Orders
// No order, each read "GOLD => 414.011" (lib/stockOutItems.ts, as NEW OUT).
const itemOptions = computed(() => stockOutItemOptions(props.items, balances.gramsByItem.value))
const userOptions = computed(() =>
  props.users.filter((u) => u.id !== props.headId).map((u) => ({ value: u.id, label: stockUserLabel(u) })),
)

// Customer Touch: the picked user's customer touches (display only).
const touchMappings = ref<CustomerTouchUserMapping[]>([])
const customerTouchId = ref<number | null>(null)
const touchOptions = computed(() =>
  touchMappings.value
    .filter((m) => m.is_active)
    .map((m) => ({ value: m.customer_touch_id, label: m.customer_touch?.item_name ?? `#${m.customer_touch_id}` })),
)
watch(
  userId,
  async (id) => {
    customerTouchId.value = null
    touchMappings.value = []
    if (id === null) return
    try {
      touchMappings.value = await customerTouchMappingsApi.list(id)
    } catch {
      // Non-critical: the list just stays empty.
    }
  },
  { immediate: true },
)

function makeRow(): GmsRow {
  return { item_id: null, grams: 0, stone: 0, wastage: 0, hall_mark: GMS_NEW_ROW_TOUCH, mtouch: GMS_NEW_ROW_TOUCH }
}
const rows = ref<GmsRow[]>([makeRow()])
const totals = computed(() => gmsTotals(rows.value))
const isSaving = ref(false)
const userError = ref('')
watch(userId, (id) => {
  if (id !== null) userError.value = ''
})

function itemName(itemId: number) {
  return props.items.find((i) => i.item_id === itemId)?.item_name ?? 'This item'
}

const metalPickerRowIndex = ref<number | null>(null)
function onItemSelect(row: GmsRow, index: number, itemId: number | null) {
  row.item_id = itemId
  const item = props.items.find((i) => i.item_id === itemId)
  if (item) {
    row.hall_mark = item.item_touch
    row.mtouch = item.item_touch
  }
  checkAvailable(row)
  if (!isIn.value && isMetalItem(item)) metalPickerRowIndex.value = index
}
function handleMetalConfirm(selection: MetalPickerSelection[]) {
  const index = metalPickerRowIndex.value
  metalPickerRowIndex.value = null
  const source = index === null ? undefined : rows.value[index]
  if (index === null || !source || selection.length === 0) return
  rows.value.splice(
    index,
    1,
    ...selection.map((lot) => ({ ...source, grams: lot.taken, hall_mark: lot.touch })),
  )
}

// "Stock Not Available" (OUT only): rows of the same item added together.
function availabilityError(itemId: number | null): string | null {
  if (itemId === null || isIn.value) return null
  const available = balances.gramsOf(itemId)
  const asked = gramsByItem(rows.value, (r) => r.item_id, (r) => r.grams).get(itemId) ?? 0
  return exceedsAvailable(available, asked) ? stockNotAvailableMessage(itemName(itemId), available ?? 0) : null
}
function checkAvailable(row: GmsRow) {
  if (!row.grams) return
  const message = availabilityError(row.item_id)
  if (message) {
    toast.show(message, 'error')
    // Cleared on the next tick: set and cleared in one tick, the box would keep the typed text.
    void nextTick(() => (row.grams = null))
  }
}

const num = (v: string | number) => (v === '' ? null : Number(v))

function validate(): string | null {
  if (userId.value === null) {
    userError.value = 'Choose User.'
    return 'Choose the user.'
  }
  for (const [index, row] of rows.value.entries()) {
    const label = `Row ${index + 1}`
    if (row.item_id === null) return `${label}: select an item.`
    if (row.grams === null || row.grams <= 0) return `${label}: grams must be greater than 0.`
    if ((row.stone ?? 0) < 0) return `${label}: stone can't be below 0.`
    if ((row.wastage ?? 0) < 0) return `${label}: wastage can't be below 0.`
    if (row.hall_mark === null || row.hall_mark < 0 || row.hall_mark > 100) return `${label}: Hallmark must be between 0 and 100.`
    if ((row.mtouch ?? 0) < 0) return `${label}: MTouch can't be below 0.`
    const unavailable = availabilityError(row.item_id)
    if (unavailable) return unavailable
  }
  return null
}

function payloadItems(): GmsOutItemInput[] {
  return rows.value.map((row) => ({
    item_id: row.item_id,
    grams: row.grams,
    stone: row.stone ?? 0,
    thread: 0,
    wastage: row.wastage ?? 0,
    hall_mark: row.hall_mark,
    mtouch: row.mtouch ?? 0,
    mtouch_wastage: gmsMtouchWastage(row),
  }))
}

async function save() {
  if (isSaving.value) return
  const error = validate()
  if (error) {
    toast.show(error, 'error')
    return
  }
  isSaving.value = true
  try {
    const items = payloadItems()
    const result = isIn.value
      ? await stockApi.postGmsIn({ given_by: userId.value, given_to: props.headId, items }, props.headId)
      : await stockApi.postGmsOut({ given_by: props.headId, given_to: userId.value, items }, props.headId)
    toast.show(`${isIn.value ? 'GMS IN' : 'GMS OUT'} recorded — ${result.length} item(s).`, 'success')
    emit('saved')
  } catch (err) {
    if (err instanceof ApiError) {
      toast.show(err.errors ? (Object.values(err.errors)[0]?.[0] ?? err.message) : err.message, 'error')
    } else {
      toast.show(`Failed to record the ${isIn.value ? 'GMS IN' : 'GMS OUT'}.`, 'error')
    }
  } finally {
    isSaving.value = false
  }
}

function fmt(value: number) {
  return Number.isFinite(value) ? value.toFixed(3) : ''
}
function fmtPlain(value: number) {
  return Number.isFinite(value) ? String(Math.round(value * 1000) / 1000) : ''
}
</script>

<template>
  <BaseModal title="Create new Gms Entry" max-width="max-w-[900px]" @close="emit('close')">
    <div class="flex flex-col" :data-direction="direction">
      <!-- Users 390 and Customer Touch 250, 30 apart (legacy). -->
      <div class="flex flex-wrap gap-x-[30px] gap-y-2 sm:px-[15px]">
        <div class="w-full sm:w-[390px]">
          <label for="gms_user" class="mb-[5px] block text-[14px] font-bold text-slate-800">Users</label>
          <div class="legacy-h30">
            <BaseSelect id="gms_user" v-model="userId" placeholder="Choose User" :options="userOptions" :error="userError" />
          </div>
        </div>
        <div class="w-full sm:w-[250px]">
          <label for="gms_customer_touch" class="mb-[5px] block text-[14px] font-bold text-slate-800">Customer Touch</label>
          <div class="legacy-h30">
            <BaseSelect
              id="gms_customer_touch"
              v-model="customerTouchId"
              placeholder="Select Customer Touch ..."
              :options="touchOptions"
              title="Shown as on the legacy dialog; not saved"
            />
          </div>
        </div>
      </div>

      <div class="mt-[15px] flex justify-end">
        <BaseButton size="legacy" variant="inflow" type="button" class="w-[51px] justify-center" @click="rows.push(makeRow())">
          Add
        </BaseButton>
      </div>

      <div class="relative mt-[15px] overflow-x-auto">
        <table
          class="legacy-grid w-full min-w-[820px] table-fixed border-collapse text-sm text-slate-900 [&_td+td]:border-l [&_td+td]:border-slate-200 [&_th+th]:border-l [&_th+th]:border-slate-200"
        >
          <colgroup>
            <!-- Item 230: the longest "FITEM(H MADE) => 91.692" reads in full. -->
            <col class="w-[230px]" />
            <col class="w-[80px]" />
            <col class="w-[80px]" />
            <col class="w-[80px]" />
            <col class="w-[80px]" />
            <col class="w-[80px]" />
            <col class="w-[86px]" />
            <col class="w-[82px]" />
            <col />
          </colgroup>
          <thead>
            <tr class="h-[58px] bg-slate-100 text-left text-[14px] text-slate-800">
              <th class="px-[6px] font-normal">Item</th>
              <th class="px-[6px] font-normal">Grams</th>
              <th class="px-[6px] font-normal">Stone</th>
              <th class="px-[6px] font-normal">Wastage</th>
              <th class="px-[6px] font-normal">Hallmark</th>
              <th class="px-[6px] font-normal">MTouch</th>
              <th class="px-[6px] font-normal">MTouch Wastage</th>
              <th class="px-[6px] font-normal">Total</th>
              <th class="px-[6px] font-normal">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in rows" :key="index" class="border-b border-slate-300 align-top">
              <td class="relative px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseSelect
                    :model-value="row.item_id"
                    placeholder="Item"
                    aria-label="Item"
                    :options="itemOptions"
                    wrap-labels
                    plain-arrows
                    no-clear
                    :panel-min-width="180"
                    @update:model-value="(v) => onItemSelect(row, index, v as number | null)"
                  />
                </div>
                <button
                  v-if="!isIn && isMetalItem(items.find((i) => i.item_id === row.item_id))"
                  type="button"
                  class="mt-[4px] text-xs font-medium text-gold-700 hover:text-ink-900"
                  @click="metalPickerRowIndex = index"
                >
                  Pick lots…
                </button>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.grams === null ? '' : String(row.grams)"
                    type="number" step="0.001" aria-label="Grams"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => { row.grams = num(v); checkAvailable(row) }"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.stone === null ? '' : String(row.stone)"
                    type="number" step="0.001" aria-label="Stone"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => (row.stone = num(v))"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.wastage === null ? '' : String(row.wastage)"
                    type="number" step="0.001" aria-label="Wastage %" title="Wastage %"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => (row.wastage = num(v))"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.hall_mark === null ? '' : String(row.hall_mark)"
                    type="number" step="0.001" aria-label="Hallmark"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => (row.hall_mark = num(v))"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.mtouch === null ? '' : String(row.mtouch)"
                    type="number" step="0.001" aria-label="MTouch"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => (row.mtouch = num(v))"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <output class="legacy-box w-full" aria-label="MTouch Wastage">{{ fmt(gmsMtouchWastage(row)) }}</output>
              </td>
              <td class="px-[6px] py-[8px]">
                <output class="legacy-box w-full text-gold-700" aria-label="Total">{{ fmt(gmsTotal(row)) }}</output>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="flex h-[30px] items-center">
                  <button
                    type="button"
                    class="flex h-[22px] w-[21px] items-center justify-center rounded-[3px] bg-outflow-600 text-white hover:bg-outflow-700 disabled:opacity-40"
                    aria-label="Remove row"
                    title="Remove row"
                    :disabled="rows.length === 1"
                    @click="rows.splice(index, 1)"
                  >
                    <Minus class="h-3 w-3" />
                  </button>
                </div>
              </td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="h-[37px] bg-slate-100 font-figure text-[13px] tabular-nums text-slate-900">
              <td class="px-[6px] font-sans text-[14px]">Total</td>
              <td class="px-[6px] text-right">{{ fmtPlain(totals.grams) }}</td>
              <td class="px-[6px] text-right">{{ fmtPlain(totals.stone) }}</td>
              <td class="px-[6px] text-right">
                {{ fmtPlain(totals.wastage) }}<br /><span class="text-slate-600">( {{ fmt(totals.wastageGrams) }} )</span>
              </td>
              <td />
              <td />
              <td class="px-[6px] text-right">{{ fmt(totals.mtouchWastage) }}</td>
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
      v-if="metalPickerRowIndex !== null && rows[metalPickerRowIndex]?.item_id"
      :item-id="rows[metalPickerRowIndex]!.item_id!"
      :user-id="headId"
      :required="rows[metalPickerRowIndex]!.grams ?? 0"
      @close="metalPickerRowIndex = null"
      @confirm="handleMetalConfirm"
    />
  </BaseModal>
</template>
