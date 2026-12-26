<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { Printer } from 'lucide-vue-next'
import BaseInput from '@/components/ui/BaseInput.vue'
import { headStocksApi } from '@/lib/headStocksApi'
import { ApiError } from '@/lib/api'
import { formatDateTime, nowTimestamp } from '@/lib/date'
import { useAuthStore } from '@/stores/auth'
import type { HeadStockSummary } from '@/types'

/*
|--------------------------------------------------------------------------
| Head Stocks panel — GET /stock-details/head-stocks
|--------------------------------------------------------------------------
| Legacy "Stock Details" screen's top-left item-wise balance summary for
| the logged-in head: grams/%/purity per item, plus grand total, cash
| balance, and active-orders weight. The date/time fields replay the
| balance as of that moment (head_txn_from_date/head_txn_from_time);
| left blank, the backend returns live totals.
|
| The printer button prints a compact slip — head name, timestamp, and an
| Item Name/Grams/Purity table — not the whole page. It renders from the
| same `summary` object as the on-screen table, so the two can never
| disagree; only the presentation differs (the on-screen "%" column is
| dropped, and zero-purity rows print blank rather than "0.000", matching
| the legacy slip). Isolation follows ThermalPrintModal's pattern: an
| @media print block hides `body *` and re-shows one print root, rather
| than a second window that popup blockers would eat.
|--------------------------------------------------------------------------
*/

const auth = useAuthStore()

const summary = ref<HeadStockSummary | null>(null)
const isLoading = ref(false)
const loadError = ref('')
const asOfDate = ref('')
const asOfTime = ref('')

function formatNumber(value: number) {
  return Number.isFinite(value)
    ? value.toLocaleString(undefined, { minimumFractionDigits: 3, maximumFractionDigits: 3 })
    : '0.000'
}

async function load() {
  if (!auth.user) return
  isLoading.value = true
  loadError.value = ''
  try {
    summary.value = await headStocksApi.get(auth.user.user_id, {
      head_txn_from_date: asOfDate.value || undefined,
      head_txn_from_time: asOfTime.value || undefined,
    })
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load head stocks.'
  } finally {
    isLoading.value = false
  }
}

onMounted(load)
watch([asOfDate, asOfTime], load)

// The signed-in head's name titles the slip.
//
// Known gap: the legacy slip reads "NIHAA(PR)" — name plus the user's
// `type`, the same convention UserPickerPanel's formatUserLabel uses. The
// login response (AuthUser) carries only user_id/name/user_name/role_id,
// so `type` is not available here and the suffix cannot be reproduced
// without either adding it to the auth payload (backend) or fetching
// GET /user-details/{id} just for this label. Printing the bare name
// rather than inventing a suffix.
const printTitle = computed(() => auth.user?.name || auth.user?.user_name || '')

// Blank, not "0.000": non-metal items (stone, f-items) carry no purity and
// the legacy slip leaves that cell empty so the column reads as gold only.
function formatPurity(value: number) {
  return value === 0 ? '' : formatNumber(value)
}

// Cash and active orders print as plain figures, without the 3-decimal
// weight formatting the gram columns use.
function formatPlain(value: number) {
  return Number.isFinite(value) ? value.toLocaleString(undefined, { maximumFractionDigits: 3 }) : '0'
}

// Stamped when the button is pressed. With an as-of filter set, the slip is
// labelled with that moment rather than "now" — otherwise a replayed
// balance would print under the wrong time.
const printedAt = ref('')

// The print isolation is keyed off a body class rather than applying to
// every print. TransactionHistoryPanel sits on this same page and prints
// the whole page by design — an unconditional `body * { visibility:hidden }`
// would silently turn its print into this slip.
const PRINT_BODY_CLASS = 'printing-head-stock'

async function printPanel() {
  printedAt.value = asOfDate.value ? formatDateTime(`${asOfDate.value} ${asOfTime.value || '00:00'}:00`) : nowTimestamp()
  document.body.classList.add(PRINT_BODY_CLASS)
  // Let the stamp render before the browser snapshots the page.
  await nextTick()
  // afterprint rather than a synchronous cleanup: window.print() blocks
  // until the dialog closes in Chrome but returns immediately in Safari,
  // where removing the class here would strip the styling mid-print.
  window.addEventListener('afterprint', () => document.body.classList.remove(PRINT_BODY_CLASS), {
    once: true,
  })
  window.print()
}

defineExpose({ refresh: load })
</script>

<template>
  <!--
    The legacy layout (2026-12-24, at 1366 × 768): "Head Stocks :" with the
    print icon beside it, the date and time 30px in, then a plain table
    15px in, 305px wide, no card. Same data, filters and print as before.
  -->
  <div>
    <h2 class="flex h-[22px] items-center gap-[4px] text-[14px] font-medium text-slate-800">
      Head Stocks :
      <button
        type="button"
        class="flex h-[22px] w-[23px] items-center justify-center rounded-[3px] bg-outflow-600 text-white hover:bg-outflow-700 disabled:cursor-not-allowed disabled:opacity-40"
        aria-label="Print head stocks"
        title="Print head stocks slip"
        :disabled="!summary"
        @click="printPanel"
      >
        <Printer class="h-3 w-3" />
      </button>
    </h2>

    <!--
      Labelled "As of" because that is what these do — replay the balance at
      that moment — and two bare date/time boxes didn't say so. Blank = live.
    -->
    <!--
      Each input sits in its own min-w-0 box: BaseInput forwards `class` to
      the <input>, not its wrapper, so flex sizing has to live out here or
      the native time field pushes past the panel edge.
    -->
    <!-- Blank date and time = live; otherwise the balance as of then. -->
    <div class="mt-[10px] ml-[30px] flex gap-[16px]">
      <div class="legacy-h34 w-[162px] min-w-0">
        <BaseInput v-model="asOfDate" type="date" aria-label="As of date" title="As of date" clearable />
      </div>
      <div class="legacy-h34 w-[139px] min-w-0">
        <BaseInput v-model="asOfTime" type="time" aria-label="As of time" title="As of time" clearable />
      </div>
    </div>

    <p v-if="loadError" class="ml-[15px] py-2 text-sm text-red-700">{{ loadError }}</p>

    <div v-else-if="isLoading && !summary" class="ml-[15px] w-[calc(100%-60px)] min-w-[290px] py-6 text-center text-sm text-slate-500">
      Loading head stocks…
    </div>

    <table v-else-if="summary" class="legacy-bordered [&_td]:px-[2px] [&_th]:px-[2px] ml-[15px] w-[calc(100%-60px)] min-w-[290px] max-w-[460px] table-fixed text-[14px] leading-[21px] text-slate-900">
      <colgroup>
        <col class="w-[112px]" />
        <col class="w-[24px]" />
        <col class="w-[62px]" />
        <col class="w-[48px]" />
        <col class="w-[59px]" />
      </colgroup>
      <thead>
        <tr class="font-semibold">
          <th scope="col" class="text-center">Item Name</th>
          <th scope="col" class="text-center" title="Not kept in this app">(g)</th>
          <th scope="col" class="text-right">Grams</th>
          <th scope="col" class="text-right">%</th>
          <th scope="col" class="text-right">Purity</th>
        </tr>
      </thead>
      <tbody>
        <tr v-if="summary.items.length === 0">
          <td colspan="5" class="py-3 text-center text-slate-500">No items mapped yet.</td>
        </tr>
        <tr v-for="item in summary.items" :key="item.item_id" class="border-t border-slate-200/70">
          <td class="font-semibold break-words" :title="item.item_name">{{ item.item_name }}</td>
          <td></td>
          <td class="text-right font-figure tabular-nums">{{ formatNumber(item.grams) }}</td>
          <td class="pl-[3px] text-right font-figure tabular-nums">{{ formatNumber(item.percentage) }}</td>
          <td class="pl-[3px] text-right font-figure tabular-nums">{{ formatNumber(item.purity) }}</td>
        </tr>
      </tbody>
      <tfoot>
        <tr class="border-t border-slate-800 font-semibold">
          <td>Total</td>
          <td></td>
          <td class="text-right font-figure tabular-nums">{{ formatNumber(summary.totals.grams) }}</td>
          <td></td>
          <td class="text-right font-figure tabular-nums">{{ formatNumber(summary.totals.purity) }}</td>
        </tr>
        <tr class="border-t border-slate-800">
          <td class="font-semibold" colspan="3">Cash</td>
          <td colspan="2" class="text-right font-figure tabular-nums">{{ formatNumber(summary.cash_balance) }}</td>
        </tr>
        <tr class="border-t border-slate-200/70">
          <td class="font-semibold" colspan="3">Active Orders</td>
          <td colspan="2" class="text-right font-figure tabular-nums">{{ formatNumber(summary.active_orders) }}</td>
        </tr>
      </tfoot>
    </table>
  </div>

  <!--
    Print-only slip. Hidden on screen (`hidden`), laid out only for print
    (`print:block`) — the @media block below then hides everything else on
    the page so this is all that reaches the printer.
  -->
  <div v-if="summary" class="head-stock-print-root hidden">
    <table>
      <tbody>
        <tr>
          <td colspan="3" class="hs-title">{{ printTitle }}</td>
        </tr>
        <tr>
          <td colspan="3" class="hs-stamp">{{ printedAt }}</td>
        </tr>
        <tr>
          <th>Item Name</th>
          <th>Grams</th>
          <th>Purity</th>
        </tr>
        <tr v-for="item in summary.items" :key="item.item_id">
          <td class="hs-name">{{ item.item_name }}</td>
          <td class="hs-num">{{ formatNumber(item.grams) }}</td>
          <td class="hs-num">{{ formatPurity(item.purity) }}</td>
        </tr>
        <tr>
          <td class="hs-name">Total</td>
          <td class="hs-num">{{ formatNumber(summary.totals.grams) }}</td>
          <td class="hs-num">{{ formatNumber(summary.totals.purity) }}</td>
        </tr>
        <tr>
          <td colspan="2" class="hs-name">Cash</td>
          <td class="hs-num">{{ formatPlain(summary.cash_balance) }}</td>
        </tr>
        <tr>
          <td colspan="2" class="hs-name">Active Orders</td>
          <td class="hs-num">{{ formatPlain(summary.active_orders) }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<!--
  Not scoped: the @media print rule has to reach `body *` to hide the rest
  of the app, which a scoped style cannot do. Every other selector is
  namespaced under .head-stock-print-root so nothing leaks.
-->
<style>
.head-stock-print-root table {
  border-collapse: collapse;
  width: 2.9in;
  color: #000;
  font-size: 11px;
}

.head-stock-print-root th,
.head-stock-print-root td {
  border: 1px solid #000;
  padding: 2px 6px;
}

.head-stock-print-root th,
.head-stock-print-root .hs-title,
.head-stock-print-root .hs-stamp,
.head-stock-print-root .hs-name {
  text-align: center;
  font-weight: 700;
}

.head-stock-print-root .hs-num {
  text-align: right;
  font-variant-numeric: tabular-nums;
}

/*
  Scoped to the body class set by printPanel(), so this only takes effect
  for *this* panel's print button. Any other print on the page (Transaction
  History prints the whole page) is left exactly as it was.
*/
@media print {
  body.printing-head-stock * {
    visibility: hidden;
  }

  body.printing-head-stock .head-stock-print-root,
  body.printing-head-stock .head-stock-print-root * {
    visibility: visible;
  }

  /* Beats Tailwind's `.hidden` on specificity, so the slip only ever
     appears for its own print and never on screen. */
  body.printing-head-stock .head-stock-print-root {
    display: block;
    position: fixed;
    inset: 0;
    margin: 0;
    padding: 0;
  }
}
</style>
