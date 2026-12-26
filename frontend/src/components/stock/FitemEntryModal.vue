<script setup lang="ts">
import { computed, onMounted, ref, nextTick } from 'vue'
import { Minus } from 'lucide-vue-next'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import { stockApi } from '@/lib/stockApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { userOptionLabel } from '@/lib/userLabel'
import { useItemBalances } from '@/lib/ownItemBalances'
import { itemGramsLabel } from '@/lib/stockOutItems'
import { exceedsAvailable, fitemFigures, gramsByItem, stockNotAvailableMessage } from '@/lib/stockFormulas'
import { ApiError } from '@/lib/api'
import { useToastStore } from '@/stores/toast'
import type { FitemItemInput, Item, UserDetailListItem } from '@/types'

/*
|--------------------------------------------------------------------------
| Fitem OUT / IN — the legacy "Create new Fitem Entry" pop-up (2026-12-24)
|--------------------------------------------------------------------------
| Opens from a NEW OUT or NEW IN row when its item has "Is Need Fitem
| Shown" on (FITEM, FITEM(H MADE)…), as the legacy screen does, and saves
| on its own: POST /fitems with type OUT (from the signed-in head to the
| user picked here) or IN (from that user to the head). The user starts on
| the page's user. The server records a real stock movement of type FITEM:
| both balances move, with a bill, OB/CB and a fitem_histories row
| (StockOutService::createStockOut / StockInService::createStockIn).
|
| Rows as the legacy pop-up (the same form both ways): Item (FITEM items
| only, with your grams), Grams, Touch, MTouch (starts at the item's
| touch), Wastage = grams × (touch − MTouch) ÷ 100 and Total = grams ×
| touch ÷ 100, both worked out, with a Total row. On OUT, grams above what
| you hold are refused ("Stock Not Available"), as there and on the
| server; an IN takes nothing from you, so it has no such check.
|
| Layout (2026-12-26): the legacy places and the GMS dialog's look (Users
| 390, a green Add, a grey heading band, Wastage and Total in figure boxes,
| a red −, the Total row, Close left and Save right; no OUT / IN badge, as
| the legacy title has none).
|
| Left out: the legacy Customer Touch dropdown (picking one changes
| nothing there; its code is commented out) and the hidden Box column.
|--------------------------------------------------------------------------
*/

const props = withDefaults(
  defineProps<{
    items: Item[]
    itemId: number
    headId: number
    /** The page's user: who receives an OUT, who gives an IN. */
    userId: number | null
    direction?: 'out' | 'in'
  }>(),
  { direction: 'out' },
)
const emit = defineEmits<{ close: []; saved: [] }>()

const toast = useToastStore()
const balances = useItemBalances(() => props.headId)
const isIn = computed(() => props.direction === 'in')

const fitemItems = computed(() => props.items.filter((i) => i.is_need_fitem_shown))
// "FITEM => 9.253" (the head's grams), as the NEW OUT row (2026-12-25).
const itemOptions = computed(() =>
  fitemItems.value.map((i) => ({ value: i.item_id, label: itemGramsLabel(i, balances.gramsByItem.value) })),
)

// The users mapped to the signed-in user, as on the Stocks page's Users list.
const users = ref<UserDetailListItem[]>([])
const userId = ref<number | null>(props.userId)
const userOptions = computed(() =>
  users.value.filter((u) => u.id !== props.headId).map((u) => ({ value: u.id, label: userOptionLabel(u) })),
)
onMounted(async () => {
  try {
    users.value = await userDetailsApi.list(undefined, 'stock', { mappedOnly: true })
  } catch (err) {
    toast.show(err instanceof ApiError ? err.message : 'Failed to load users.', 'error')
  }
})

function itemTouch(itemId: number | null): number | null {
  const item = props.items.find((i) => i.item_id === itemId)
  return item ? item.item_touch : null
}
function makeRow(itemId: number | null): FitemItemInput {
  return { item_id: itemId, grams: null, touch: null, mtouch: itemTouch(itemId) }
}
const rows = ref<FitemItemInput[]>([makeRow(props.itemId)])
const isSaving = ref(false)
const userError = ref('')

// The legacy title: "Create new Fitem Entry : Available => N" (the opening item).
const title = computed(() => {
  const available = balances.gramsOf(props.itemId)
  return `Create new Fitem Entry : Available => ${available === null ? '…' : available.toFixed(3)}`
})

function onItemSelect(row: FitemItemInput, itemId: number | null) {
  row.item_id = itemId
  row.mtouch = itemTouch(itemId)
  checkAvailable(row)
}

function availabilityError(itemId: number | null): string | null {
  if (itemId === null || isIn.value) return null
  const available = balances.gramsOf(itemId)
  const asked = gramsByItem(rows.value, (r) => r.item_id, (r) => r.grams).get(itemId) ?? 0
  if (!exceedsAvailable(available, asked)) return null
  return stockNotAvailableMessage(props.items.find((i) => i.item_id === itemId)?.item_name ?? 'This item', available ?? 0)
}
function checkAvailable(row: FitemItemInput) {
  if (row.grams === null) return
  const message = availabilityError(row.item_id)
  if (message) {
    toast.show(message, 'error')
    // Cleared on the next tick: set and cleared in one tick, the box would keep the typed text.
    void nextTick(() => (row.grams = null))
  }
}

const num = (v: string | number) => (v === '' ? null : Number(v))

const totals = computed(() => {
  const t = { grams: 0, touch: 0, mtouch: 0, wastage: 0, total: 0 }
  for (const row of rows.value) {
    t.grams += row.grams ?? 0
    t.touch += row.touch ?? 0
    t.mtouch += row.mtouch ?? 0
    const f = fitemFigures(row.grams, row.touch, row.mtouch)
    t.wastage += f?.wastage ?? 0
    t.total += f?.total ?? 0
  }
  return t
})

function validate(): string | null {
  userError.value = userId.value === null ? 'Choose the user.' : ''
  if (userError.value) return userError.value
  for (const [index, row] of rows.value.entries()) {
    const label = `Row ${index + 1}`
    if (row.item_id === null) return `${label}: select an item.`
    if (row.grams === null || row.grams <= 0) return `${label}: grams must be greater than 0.`
    if (row.touch === null || row.touch < 0 || row.touch > 100) return `${label}: touch must be between 0 and 100.`
    if (row.mtouch === null || row.mtouch < 0 || row.mtouch > 100) return `${label}: MTouch must be between 0 and 100.`
    const unavailable = availabilityError(row.item_id)
    if (unavailable) return unavailable
  }
  return null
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
    await stockApi.postFitem(
      isIn.value
        ? { given_by: userId.value!, given_to: props.headId, items: rows.value }
        : { given_by: props.headId, given_to: userId.value!, items: rows.value },
      isIn.value ? 'IN' : 'OUT',
    )
    toast.show(isIn.value ? 'Fitem IN recorded.' : 'Fitem OUT recorded.', 'success')
    emit('saved')
  } catch (err) {
    if (err instanceof ApiError) {
      toast.show(err.errors ? (Object.values(err.errors)[0]?.[0] ?? err.message) : err.message, 'error')
    } else {
      toast.show(isIn.value ? 'Failed to record the Fitem IN.' : 'Failed to record the Fitem OUT.', 'error')
    }
  } finally {
    isSaving.value = false
  }
}

function fmt(value: number | undefined) {
  return value === undefined ? '' : value.toFixed(3)
}
</script>

<template>
  <BaseModal :title="title" title-class="plain-arrows" max-width="max-w-[900px]" @close="emit('close')">
    <div class="flex flex-col" :data-direction="direction" data-dialog="fitem">
      <!-- Users 390 (legacy place; its Customer Touch is left out, agreed). -->
      <div class="flex flex-wrap gap-x-[30px] gap-y-2 sm:px-[15px]">
        <div class="w-full sm:w-[390px]">
          <label for="fitem_user" class="mb-[5px] block text-[14px] font-bold text-slate-800">Users</label>
          <div class="legacy-h30">
            <BaseSelect id="fitem_user" v-model="userId" placeholder="Choose User" :options="userOptions" :error="userError" />
          </div>
        </div>
      </div>

      <div class="mt-[15px] flex justify-end">
        <BaseButton size="legacy" variant="inflow" type="button" class="w-[51px] justify-center" @click="rows.push(makeRow(itemId))">
          Add
        </BaseButton>
      </div>

      <div class="relative mt-[15px] overflow-x-auto">
        <table
          class="legacy-grid w-full min-w-[760px] table-fixed border-collapse text-sm text-slate-900 [&_td+td]:border-l [&_td+td]:border-slate-200 [&_th+th]:border-l [&_th+th]:border-slate-200"
        >
          <colgroup>
            <col class="w-[190px]" />
            <col class="w-[112px]" />
            <col class="w-[112px]" />
            <col class="w-[112px]" />
            <col class="w-[112px]" />
            <col class="w-[112px]" />
            <col />
          </colgroup>
          <thead>
            <tr class="h-[39px] bg-slate-100 text-left text-[14px] text-slate-800">
              <th class="px-[6px] font-normal">Item</th>
              <th class="px-[6px] font-normal">Grams</th>
              <th class="px-[6px] font-normal">Touch</th>
              <th class="px-[6px] font-normal">MTouch</th>
              <th class="px-[6px] font-normal">Wastage</th>
              <th class="px-[6px] font-normal">Total</th>
              <th class="px-[6px] font-normal">Action</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in rows" :key="index" class="border-b border-slate-300 align-top" data-row="fitem">
              <td class="px-[6px] py-[8px]">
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
                    @update:model-value="(v) => onItemSelect(row, v as number | null)"
                  />
                </div>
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
                    :model-value="row.touch === null ? '' : String(row.touch)"
                    type="number" step="0.001" aria-label="Touch"
                    class="no-spin text-right font-figure tabular-nums"
                    @update:model-value="(v) => (row.touch = num(v))"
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
                <output class="legacy-box w-full" aria-label="Wastage">{{ fmt(fitemFigures(row.grams, row.touch, row.mtouch)?.wastage) }}</output>
              </td>
              <td class="px-[6px] py-[8px]">
                <output class="legacy-box w-full text-gold-700" aria-label="Total">{{ fmt(fitemFigures(row.grams, row.touch, row.mtouch)?.total) }}</output>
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
              <td class="px-[6px] text-right">{{ totals.grams.toFixed(3) }}</td>
              <td class="px-[6px] text-right">{{ totals.touch.toFixed(3) }}</td>
              <td class="px-[6px] text-right">{{ totals.mtouch.toFixed(3) }}</td>
              <td class="px-[6px] text-right">{{ totals.wastage.toFixed(3) }}</td>
              <td class="px-[6px] text-right text-gold-700">{{ totals.total.toFixed(3) }}</td>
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
