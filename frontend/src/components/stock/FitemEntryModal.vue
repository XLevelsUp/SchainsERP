<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Minus, Plus } from 'lucide-vue-next'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import { stockApi } from '@/lib/stockApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { userOptionLabel } from '@/lib/userLabel'
import { useItemBalances } from '@/lib/ownItemBalances'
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
const itemOptions = computed(() =>
  fitemItems.value.map((i) => ({ value: i.item_id, label: i.item_name, hint: balances.balanceHint(i.item_id) })),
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
    row.grams = null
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
  <BaseModal
    :title="title"
    :badge="isIn ? 'IN' : 'OUT'"
    :badge-class="isIn ? 'bg-emerald-600' : 'bg-red-600'"
    max-width="max-w-4xl"
    @close="emit('close')"
  >
    <div class="flex flex-col gap-3">
      <div class="max-w-xl">
        <BaseSelect
          id="fitem_user"
          v-model="userId"
          label="Users"
          size="sm"
          placeholder="Choose User"
          :options="userOptions"
          :error="userError"
        />
      </div>

      <div class="flex items-center justify-between">
        <h3 class="text-sm font-semibold text-slate-900">Items</h3>
        <BaseButton variant="secondary" size="sm" type="button" :icon="Plus" @click="rows.push(makeRow(itemId))">Add</BaseButton>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full min-w-[640px] border-collapse text-sm">
          <thead>
            <tr class="border-b border-slate-200 font-figure text-[11px] font-semibold tracking-[0.06em] text-slate-500 uppercase">
              <th class="px-1.5 py-1 text-left">Item</th>
              <th class="px-1.5 py-1 text-right">Grams</th>
              <th class="px-1.5 py-1 text-right">Touch</th>
              <th class="px-1.5 py-1 text-right">MTouch</th>
              <th class="px-1.5 py-1 text-right">Wastage</th>
              <th class="px-1.5 py-1 text-right">Total</th>
              <th class="px-1.5 py-1"><span class="sr-only">Action</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, index) in rows" :key="index" class="border-b border-slate-100 align-top">
              <td class="min-w-[160px] p-1">
                <BaseSelect
                  :model-value="row.item_id"
                  size="sm"
                  placeholder="Item"
                  aria-label="Item"
                  :options="itemOptions"
                  @update:model-value="(v) => onItemSelect(row, v as number | null)"
                />
              </td>
              <td class="w-24 p-1">
                <BaseInput
                  :model-value="row.grams === null ? '' : String(row.grams)"
                  type="number" step="0.001" size="sm" aria-label="Grams"
                  class="no-spin text-right font-figure tabular-nums"
                  @update:model-value="(v) => { row.grams = num(v); checkAvailable(row) }"
                />
              </td>
              <td class="w-24 p-1">
                <BaseInput
                  :model-value="row.touch === null ? '' : String(row.touch)"
                  type="number" step="0.001" size="sm" aria-label="Touch"
                  class="no-spin text-right font-figure tabular-nums"
                  @update:model-value="(v) => (row.touch = num(v))"
                />
              </td>
              <td class="w-24 p-1">
                <BaseInput
                  :model-value="row.mtouch === null ? '' : String(row.mtouch)"
                  type="number" step="0.001" size="sm" aria-label="MTouch"
                  class="no-spin text-right font-figure tabular-nums"
                  @update:model-value="(v) => (row.mtouch = num(v))"
                />
              </td>
              <td class="w-24 p-1 pt-2 text-right font-figure tabular-nums text-slate-600">
                {{ fmt(fitemFigures(row.grams, row.touch, row.mtouch)?.wastage) }}
              </td>
              <td class="w-24 p-1 pt-2 text-right font-figure font-medium tabular-nums text-gold-700">
                {{ fmt(fitemFigures(row.grams, row.touch, row.mtouch)?.total) }}
              </td>
              <td class="p-1 pt-1.5">
                <button
                  type="button"
                  class="rounded p-1 text-slate-400 hover:bg-outflow-50 hover:text-outflow-700 disabled:opacity-30"
                  aria-label="Remove row"
                  :disabled="rows.length === 1"
                  @click="rows.splice(index, 1)"
                >
                  <Minus class="h-3.5 w-3.5" />
                </button>
              </td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="font-figure text-[13px] font-semibold tabular-nums text-slate-900">
              <td class="px-1.5 py-1 text-xs text-slate-500">Total</td>
              <td class="px-1.5 py-1 text-right">{{ totals.grams.toFixed(3) }}</td>
              <td class="px-1.5 py-1 text-right">{{ totals.touch.toFixed(3) }}</td>
              <td class="px-1.5 py-1 text-right">{{ totals.mtouch.toFixed(3) }}</td>
              <td class="px-1.5 py-1 text-right">{{ totals.wastage.toFixed(3) }}</td>
              <td class="px-1.5 py-1 text-right text-gold-700">{{ totals.total.toFixed(3) }}</td>
              <td />
            </tr>
          </tfoot>
        </table>
      </div>

      <div class="flex items-center justify-between gap-3 border-t border-slate-200 pt-3">
        <BaseButton variant="secondary" type="button" :disabled="isSaving" @click="emit('close')">Close</BaseButton>
        <BaseButton type="button" :loading="isSaving" :disabled="isSaving" @click="save">Save</BaseButton>
      </div>
    </div>
  </BaseModal>
</template>
