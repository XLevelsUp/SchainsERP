<script setup lang="ts">
import { computed, onMounted, reactive, ref, nextTick } from 'vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import { availableMetalsApi } from '@/lib/availableMetalsApi'
import { availableLotsApi } from '@/lib/availableLotsApi'
import { ApiError } from '@/lib/api'
import { useToastStore } from '@/stores/toast'
import type { AvailableMetalRow, MetalPickerSelection } from '@/types'

/*
|--------------------------------------------------------------------------
| Metal Entry — GET /stock-details/available-metals (API doc #22)
|--------------------------------------------------------------------------
| Opens whenever a row's Item is set to the item literally named "Metal"
| (case-insensitive — the backend 400s on anything else) in StockOutPanel/
| StockInPanel/GmsOutModal/GmsInModal. userId is that form's *source*
| user for the transaction direction (given_by), not the page-level head
| unconditionally — matches AvailableMetalResource's query
| (`where('given_to', $userId)`, i.e. lots previously given TO userId that
| they're now handing further along) and its comment ("party who gave it
| to us is givenBy"): the caller is drawing down whatever was given to
| them, so userId must be that same person.
|
| Required/Taken/Remaining reproduces the legacy header exactly: Required
| seeds from the row's Grams (if any) but stays editable, Taken sums the
| Taken column live, Remaining = Required - Taken. Only rows with Taken >
| 0 are returned on Save.
|
| `source` picks which endpoint backs the list:
|   'metal' (default) — GET /stock-details/available-metals, unchanged, and
|       still what every Stock In/Out and GMS screen uses.
|   'lots'            — GET /stock-details/available-lots (PR #42), which
|       has no "must be named Metal" check. Item Change and Item Conversion
|       use it so non-metal rows can carry a stock_in_id too.
| Both are normalised to AvailableMetalRow, so everything below this line —
| and every consumer's confirm handler — is identical either way.
|--------------------------------------------------------------------------
*/

const props = withDefaults(
  defineProps<{
    itemId: number
    userId: number
    required?: number
    source?: 'metal' | 'lots'
    title?: string
  }>(),
  { source: 'metal' },
)
const emit = defineEmits<{ close: []; confirm: [rows: MetalPickerSelection[]] }>()

const toast = useToastStore()
const rows = ref<AvailableMetalRow[]>([])
const taken = reactive<Record<number, number | null>>({})
// Required starts on the row's grams when it has any, else empty (legacy).
const requiredGrams = ref<number | null>(props.required ? props.required : null)
const isLoading = ref(true)
const loadError = ref('')

async function load() {
  isLoading.value = true
  loadError.value = ''
  try {
    const data =
      props.source === 'lots'
        ? await availableLotsApi.list({ item_id: props.itemId, user_id: props.userId })
        : await availableMetalsApi.list({ item_id: props.itemId, user_id: props.userId })
    rows.value = data
    for (const row of data) {
      taken[row.id] = null
    }
  } catch (err) {
    loadError.value =
      err instanceof ApiError
        ? err.message
        : props.source === 'lots'
          ? 'Failed to load available stock lots.'
          : 'Failed to load available metal stock.'
  } finally {
    isLoading.value = false
  }
}
onMounted(load)

const totals = computed(() => {
  const grams = rows.value.reduce((sum, row) => sum + row.grams, 0)
  const purity = rows.value.reduce((sum, row) => sum + row.purity, 0)
  const takenSum = rows.value.reduce((sum, row) => sum + (taken[row.id] ?? 0), 0)
  return { grams, purity, taken: takenSum, remaining: requiredGrams.value === null ? null : requiredGrams.value - takenSum }
})

function handleSave() {
  const selection: MetalPickerSelection[] = rows.value
    .filter((row) => (taken[row.id] ?? 0) > 0)
    .map((row) => ({ ...row, taken: taken[row.id] ?? 0 }))
  emit('confirm', selection)
}

// The legacy check: Taken above the lot's balance is refused and cleared.
function onTaken(row: AvailableMetalRow, value: string | number) {
  const grams = value === '' ? null : Number(value)
  if (grams !== null && (row.balance_grams <= 0 || grams > row.balance_grams + 1e-9)) {
    taken[row.id] = grams
    // Cleared on the next tick: set and cleared in one tick, the box would keep the typed text.
    void nextTick(() => (taken[row.id] = null))
    toast.show('Stock Not Available', 'error')
    return
  }
  taken[row.id] = grams
}
/** Balance = the lot's balance − Taken, blank until Taken is typed. */
function balanceAfter(row: AvailableMetalRow): string {
  const t = taken[row.id]
  return t === null || t === undefined ? '' : (row.balance_grams - t).toFixed(3)
}

function plain(n: number): string {
  return String(Math.round(n * 1000) / 1000)
}
</script>

<template>
  <BaseModal
    :title="props.title ?? (props.source === 'lots' ? 'Select Stock Lot' : 'Metal Entry')"
    max-width="max-w-[900px]"
    @close="emit('close')"
  >
    <div class="flex flex-col" data-dialog="metal-entry">
      <!-- Required / Taken / Remaining, a third each (legacy). -->
      <div class="grid grid-cols-3 gap-x-[30px] sm:px-[15px]">
        <label class="block text-[14px] text-slate-800">
          Required:
          <div class="legacy-h30 mt-[2px]">
            <BaseInput
              :model-value="requiredGrams === null ? '' : String(requiredGrams)"
              type="number" step="0.001" aria-label="Required"
              class="no-spin font-figure tabular-nums"
              @update:model-value="(v) => (requiredGrams = v === '' ? null : Number(v))"
            />
          </div>
        </label>
        <label class="block text-[14px] text-slate-800">
          Taken:
          <output class="legacy-box mt-[2px] w-full justify-start bg-emerald-50" aria-label="Taken">{{ totals.taken.toFixed(3) }}</output>
        </label>
        <label class="block text-[14px] text-slate-800">
          Remaining:
          <output class="legacy-box mt-[2px] w-full justify-start bg-red-50" aria-label="Remaining">{{ totals.remaining === null ? '' : totals.remaining.toFixed(3) }}</output>
        </label>
      </div>

      <p v-if="loadError" class="mt-[15px] rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
        {{ loadError }}
      </p>

      <div class="relative mt-[15px] overflow-x-auto">
        <table class="legacy-bordered w-full min-w-[640px] table-fixed text-sm text-slate-900">
          <thead>
            <tr class="h-[39px] bg-slate-100 text-left text-[14px] text-slate-800">
              <th class="px-[8px] font-normal">ID</th>
              <th class="px-[8px] font-normal">Grams</th>
              <th class="px-[8px] font-normal">Touch</th>
              <th class="px-[8px] font-normal">Purity</th>
              <th class="px-[8px] font-normal">Party Name</th>
              <th class="px-[8px] font-normal">Taken</th>
              <th class="px-[8px] font-normal">Balance</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="isLoading">
              <td colspan="7" class="px-[8px] py-[14px] text-center text-slate-500">Loading…</td>
            </tr>
            <tr v-else-if="rows.length === 0 && !loadError">
              <td colspan="7" class="px-[8px] py-[14px] text-center text-slate-500">
                {{ props.source === 'lots' ? 'No stock lots available.' : 'No metal stock available.' }}
              </td>
            </tr>
            <tr v-for="row in rows" :key="row.id" class="align-top" data-row="metal-lot">
              <td class="px-[8px] py-[8px] tabular-nums">{{ row.id }}</td>
              <td class="px-[8px] py-[8px] font-figure tabular-nums">{{ plain(row.grams) }}</td>
              <td class="px-[8px] py-[8px] font-figure tabular-nums">{{ plain(row.touch) }}</td>
              <td class="px-[8px] py-[8px] font-figure tabular-nums">{{ plain(row.purity) }}</td>
              <td class="px-[8px] py-[8px]">{{ row.party_name }}</td>
              <td class="px-[8px] py-[4px]">
                <div class="legacy-h30">
                  <BaseInput
                    :id="`taken_${row.id}`"
                    :model-value="taken[row.id] == null ? '' : String(taken[row.id])"
                    type="number" step="0.001" :aria-label="`Taken from lot ${row.id}`"
                    class="no-spin font-figure tabular-nums"
                    :class="taken[row.id] ? 'bg-amber-50' : ''"
                    @update:model-value="(v) => onTaken(row, v)"
                  />
                </div>
              </td>
              <td class="px-[8px] py-[4px]">
                <output class="legacy-box w-full justify-start" :aria-label="`Balance of lot ${row.id}`">{{ balanceAfter(row) }}</output>
              </td>
            </tr>
            <tr v-if="rows.length > 0" class="h-[37px] bg-amber-50 font-figure tabular-nums">
              <td class="px-[8px] font-sans">Total</td>
              <td class="px-[8px]">{{ plain(totals.grams) }}</td>
              <td />
              <td class="px-[8px]">{{ plain(totals.purity) }}</td>
              <td />
              <td />
              <td />
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Save only, on the right (legacy); the × closes. -->
      <div class="mt-[20px] flex items-center justify-end border-t border-slate-200 pt-[15px]">
        <BaseButton type="button" :disabled="isLoading || rows.length === 0" @click="handleSave">Save</BaseButton>
      </div>
    </div>
  </BaseModal>
</template>
