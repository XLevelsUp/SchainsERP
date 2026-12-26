<script setup lang="ts">
import { computed, onMounted, ref, watch, nextTick } from 'vue'
import { Minus } from 'lucide-vue-next'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import { stockApi } from '@/lib/stockApi'
import { stockLookupsApi } from '@/lib/stockLookupsApi'
import { useItemBalances } from '@/lib/ownItemBalances'
import { exceedsAvailable, gramsByItem, stockNotAvailableMessage } from '@/lib/stockFormulas'
import { NUMERIC_WASTAGE_NEW_ROW_TOUCH, numericWastageShown } from '@/lib/numericWastage'
import { isMetalItem } from '@/lib/metalItem'
import { stockUserLabel } from '@/lib/stockUserLabel'
import { ApiError } from '@/lib/api'
import { useToastStore } from '@/stores/toast'
import type { Item, NumericWastageOutItemInput, UserDetailListItem, WastageType } from '@/types'

/*
|--------------------------------------------------------------------------
| NUMERIC WASTAGE OUT / IN — the legacy "Add Numeric Wastages" dialog
|--------------------------------------------------------------------------
| 2026-12-24, field for field and in the legacy places (read off the live
| legacy dialog at 1366 × 768, 900px wide): a green Add on the right, then
| one row per item: Item ("GOLD => 0", the head's grams), Grams, Touch,
| Pcs (No. of Pcs, Amount/Pcs under it), Wastage (the Waste dropdown, the
| wastage per piece under it), WValue, Total, and −; a Total row; Close
| left, Save right. Every field 30px, as the Stocks grids.
|
| Rules (lib/numericWastage.ts, from the legacy dialog's code): Touch starts
| at 92 and picking an item leaves it alone; the Waste dropdown fills the
| wastage per piece (and saves waste_id); WValue = pcs × wastage and Total
| = (grams + WValue) × touch ÷ 100, blank until pcs and wastage are both
| filled. Lot-picker items (METAL) aren't listed, as on the legacy dialog
| (agreed). On OUT, grams above what the head holds are refused ("Stock
| Not Available", here and on the server); IN has no such check.
|
| The legacy dialog has no user field: the entry is with the user picked on
| the Stocks page (who receives an OUT, who gives an IN). OUT also has a
| Users dropdown (asked for 2026-12-24, ours), opening on the page's user;
| picking one there picks it on the page too, as GMS. IN has none. No Date-Time or
| remarks (agreed): dated when saved. Amount/Pcs still records the cash
| payout on OUT (StockOutService::createNumericWaste). Saved at once: POST
| /stock-details/numeric-waste | numeric-waste-in. NUMERIC WASTAGE OUT used
| to add rows under NEW OUT, saved by the page's Submit; it opens this
| dialog since 2026-12-24, as the legacy button does.
|--------------------------------------------------------------------------
*/

interface NwRow {
  item_id: number | null
  grams: number | null
  touch: number | null
  no_of_pcs: number | null
  amount_pcs: number | null
  waste_id: number | null
  waste_total: number | null
}

const props = withDefaults(
  defineProps<{
    items: Item[]
    headId: number
    /** The Stocks page's users (mapped to the signed-in user), for OUT's Users. */
    users?: UserDetailListItem[]
    direction?: 'out' | 'in'
    reloadItems?: () => unknown
  }>(),
  { users: () => [], direction: 'out', reloadItems: undefined },
)
/** The Stocks page's user: who receives an OUT, who gives an IN. OUT picks it here too. */
const userId = defineModel<number | null>('userId', { default: null })
const emit = defineEmits<{ close: []; saved: []; missingUser: [] }>()

const toast = useToastStore()
const isIn = computed(() => props.direction === 'in')
const balances = useItemBalances(() => props.headId)

// OUT only (asked for 2026-12-24; the legacy dialog has no user field):
// the same list and label as the page's Users, and picking one here picks
// it on the page too (v-model:user-id), as GMS does.
const userOptions = computed(() =>
  props.users.filter((u) => u.id !== props.headId).map((u) => ({ value: u.id, label: stockUserLabel(u) })),
)
const userError = ref('')
watch(userId, (id) => {
  if (id !== null) userError.value = ''
})

const itemOptions = computed(() =>
  props.items
    .filter((i) => !isMetalItem(i))
    .map((i) => ({ value: i.item_id, label: i.item_name, hint: balances.balanceHint(i.item_id) })),
)
async function reloadItemOptions() {
  await Promise.all([props.reloadItems?.(), balances.load()])
}

const wastageTypes = ref<WastageType[]>([])
const wasteOptions = computed(() => wastageTypes.value.map((w) => ({ value: w.waste_id, label: w.waste_name })))
onMounted(async () => {
  try {
    wastageTypes.value = await stockLookupsApi.wastageTypes()
  } catch {
    // The per-piece wastage can still be typed.
  }
})

function makeRow(): NwRow {
  return {
    item_id: null,
    grams: null,
    touch: NUMERIC_WASTAGE_NEW_ROW_TOUCH,
    no_of_pcs: null,
    amount_pcs: null,
    waste_id: null,
    waste_total: null,
  }
}
const rows = ref<NwRow[]>([makeRow()])
const isSaving = ref(false)
const missingUser = ref(false)

const totals = computed(() => {
  const t = { grams: 0, pcs: 0, wastage: 0, wvalue: 0, total: 0 }
  for (const row of rows.value) {
    t.grams += row.grams ?? 0
    t.pcs += row.no_of_pcs ?? 0
    t.wastage += row.waste_total ?? 0
    const shown = numericWastageShown(row)
    t.wvalue += shown?.wvalue ?? 0
    t.total += shown?.total ?? 0
  }
  return t
})

function onWasteSelect(row: NwRow, wasteId: number | null) {
  row.waste_id = wasteId
  const waste = wastageTypes.value.find((w) => w.waste_id === wasteId)
  if (waste) row.waste_total = waste.waste_value
}

function itemName(itemId: number) {
  return props.items.find((i) => i.item_id === itemId)?.item_name ?? 'This item'
}
// "Stock Not Available" (OUT only): rows of the same item added together.
function availabilityError(itemId: number | null): string | null {
  if (itemId === null || isIn.value) return null
  const available = balances.gramsOf(itemId)
  const asked = gramsByItem(rows.value, (r) => r.item_id, (r) => r.grams).get(itemId) ?? 0
  return exceedsAvailable(available, asked) ? stockNotAvailableMessage(itemName(itemId), available ?? 0) : null
}
function checkAvailable(row: NwRow) {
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
  for (const [index, row] of rows.value.entries()) {
    const label = `Row ${index + 1}`
    if (row.item_id === null) return `${label}: select an item.`
    if (row.grams === null || row.grams <= 0) return `${label}: grams must be greater than 0.`
    if (row.touch === null || row.touch < 0 || row.touch > 100) return `${label}: touch must be between 0 and 100.`
    if (row.no_of_pcs === null || row.no_of_pcs <= 0) return `${label}: No. of Pcs must be greater than 0.`
    if ((row.amount_pcs ?? 0) < 0) return `${label}: Amount/Pcs can't be below 0.`
    if ((row.waste_total ?? 0) < 0) return `${label}: wastage can't be below 0.`
    const unavailable = availabilityError(row.item_id)
    if (unavailable) return unavailable
  }
  return null
}

async function save() {
  if (isSaving.value) return
  const receiverOrGiver = userId.value
  if (receiverOrGiver === null) {
    if (isIn.value) {
      missingUser.value = true
      emit('missingUser')
    } else {
      userError.value = 'Choose User.'
      toast.show('Choose the user.', 'error')
    }
    return
  }
  const error = validate()
  if (error) {
    toast.show(error, 'error')
    return
  }
  isSaving.value = true
  try {
    const items: NumericWastageOutItemInput[] = rows.value.map((row) => ({ ...row }))
    const result = isIn.value
      ? await stockApi.postNumericWasteIn({ given_by: receiverOrGiver, given_to: props.headId, items }, props.headId)
      : await stockApi.postNumericWasteOut({ given_by: props.headId, given_to: receiverOrGiver, items }, props.headId)
    toast.show(`Numeric wastage ${isIn.value ? 'in' : 'out'} recorded — ${result.length} item(s).`, 'success')
    emit('saved')
  } catch (err) {
    if (err instanceof ApiError) {
      toast.show(err.errors ? (Object.values(err.errors)[0]?.[0] ?? err.message) : err.message, 'error')
    } else {
      toast.show(`Failed to record the numeric wastage ${isIn.value ? 'in' : 'out'}.`, 'error')
    }
  } finally {
    isSaving.value = false
  }
}

function fmt(value: number | undefined) {
  return value === undefined || !Number.isFinite(value) ? '' : value.toFixed(3)
}
function fmtPlain(value: number) {
  return Number.isFinite(value) ? String(Math.round(value * 1000) / 1000) : ''
}
</script>

<template>
  <BaseModal title="Add Numeric Wastages" max-width="max-w-[900px]" @close="emit('close')">
    <div class="flex flex-col" :data-direction="direction">
      <p
        v-if="isIn && missingUser && userId === null"
        class="mb-[10px] rounded-[3px] border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700"
      >
        Pick a user in Users on the Stocks page first: the entry is with that user.
      </p>

      <!-- OUT: Users, 390 wide, as the GMS dialog's. -->
      <div v-if="!isIn" class="sm:px-[15px]">
        <div class="w-full sm:w-[390px]">
          <label for="nw_user" class="mb-[5px] block text-[14px] font-bold text-slate-800">Users</label>
          <div class="legacy-h30">
            <BaseSelect id="nw_user" v-model="userId" placeholder="Choose User" :options="userOptions" :error="userError" />
          </div>
        </div>
      </div>

      <div class="flex justify-end" :class="isIn ? 'mt-[30px]' : 'mt-[15px]'">
        <BaseButton size="legacy" variant="inflow" type="button" class="w-[51px] justify-center" @click="rows.push(makeRow())">
          Add
        </BaseButton>
      </div>

      <div class="relative mt-[15px] overflow-x-auto">
        <table
          class="legacy-grid w-full min-w-[820px] table-fixed border-collapse text-sm text-slate-900 [&_td+td]:border-l [&_td+td]:border-slate-200 [&_th+th]:border-l [&_th+th]:border-slate-200"
        >
          <colgroup>
            <col class="w-[155px]" />
            <col class="w-[101px]" />
            <col class="w-[101px]" />
            <col class="w-[101px]" />
            <col class="w-[109px]" />
            <col class="w-[101px]" />
            <col class="w-[101px]" />
            <col />
          </colgroup>
          <thead>
            <tr class="h-[37px] bg-slate-100 text-left text-[14px] text-slate-800">
              <th class="px-[6px] font-normal">Item</th>
              <th class="px-[6px] font-normal">Grams</th>
              <th class="px-[6px] font-normal">Touch</th>
              <th class="px-[6px] font-normal">Pcs</th>
              <th class="px-[6px] font-normal">Wastage</th>
              <th class="px-[6px] font-normal">WValue</th>
              <th class="px-[6px] font-normal">Total</th>
              <th class="px-[6px] font-normal">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in rows" :key="index" class="border-b border-slate-300 align-top">
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseSelect
                    :model-value="row.item_id"
                    placeholder="Item"
                    aria-label="Item"
                    :options="itemOptions"
                    :reload="reloadItemOptions"
                    @update:model-value="(v) => { row.item_id = v as number | null; checkAvailable(row) }"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.grams === null ? '' : String(row.grams)"
                    type="number" step="0.001" placeholder="Grams" aria-label="Grams"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => { row.grams = num(v); checkAvailable(row) }"
                  />
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <div class="legacy-h30">
                  <BaseInput
                    :model-value="row.touch === null ? '' : String(row.touch)"
                    type="number" step="0.001" placeholder="Touch" aria-label="Touch"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => (row.touch = num(v))"
                  />
                </div>
              </td>
              <!-- Pcs: No. of Pcs, Amount/Pcs under it. -->
              <td class="px-[6px] py-[8px]">
                <div class="flex flex-col gap-[8px]">
                  <div class="legacy-h30">
                    <BaseInput
                      :model-value="row.no_of_pcs === null ? '' : String(row.no_of_pcs)"
                      type="number" step="1" placeholder="No. of Pcs." aria-label="No. of Pcs"
                      class="no-spin text-right font-figure tabular-nums"
                      @update:model-value="(v) => (row.no_of_pcs = num(v))"
                    />
                  </div>
                  <div class="legacy-h30">
                    <BaseInput
                      :model-value="row.amount_pcs === null ? '' : String(row.amount_pcs)"
                      type="number" step="0.001" placeholder="Amount/Pcs" aria-label="Amount/Pcs"
                      class="no-spin text-right font-figure tabular-nums"
                      @update:model-value="(v) => (row.amount_pcs = num(v))"
                    />
                  </div>
                </div>
              </td>
              <!-- Wastage: the Waste dropdown, the wastage per piece under it. -->
              <td class="px-[6px] py-[8px]">
                <div class="flex flex-col gap-[8px]">
                  <div class="legacy-h30">
                    <BaseSelect
                      :model-value="row.waste_id"
                      placeholder="Waste"
                      aria-label="Waste"
                      title="Waste: fills the wastage per piece"
                      :options="wasteOptions"
                      @update:model-value="(v) => onWasteSelect(row, v as number | null)"
                    />
                  </div>
                  <div class="legacy-h30">
                    <BaseInput
                      :model-value="row.waste_total === null ? '' : String(row.waste_total)"
                      type="number" step="0.00001" placeholder="Wastage" aria-label="Wastage" title="Wastage per piece, grams"
                      class="no-spin text-right font-figure tabular-nums"
                      @update:model-value="(v) => (row.waste_total = num(v))"
                    />
                  </div>
                </div>
              </td>
              <td class="px-[6px] py-[8px]">
                <output class="legacy-box w-full" aria-label="WValue">{{ fmt(numericWastageShown(row)?.wvalue) }}</output>
              </td>
              <td class="px-[6px] py-[8px]">
                <output class="legacy-box w-full text-gold-700" aria-label="Total">{{ fmt(numericWastageShown(row)?.total) }}</output>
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
              <td />
              <td class="px-[6px] text-right">{{ fmtPlain(totals.pcs) }}</td>
              <td class="px-[6px] text-right">{{ fmtPlain(totals.wastage) }}</td>
              <td class="px-[6px] text-right">{{ fmt(totals.wvalue) }}</td>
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
  </BaseModal>
</template>
