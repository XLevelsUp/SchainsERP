<script setup lang="ts">
import { computed } from 'vue'
import {
  cashPrintColumns,
  cashPrintDateRange,
  cashPrintTotal,
  formatPrintAmount,
  SECTION_TITLES,
  type CashHistoryDirection,
} from '@/lib/cashHistoryPrint'
import type { CashTxnHistoryRow } from '@/types'

/*
| Cash Management's Print (agreed 2026-12-19, lib/cashHistoryPrint.ts): the
| Paid lines, then the Received lines on a new page. Print-only: teleported
| to <body> and shown only while <body> carries `printing-cash-history`
| (CashManagementView sets it around window.print()), so the rest of the app
| drops out of the print and the sections page normally.
*/

const props = defineProps<{
  companyName: string
  headName: string
  /** The picked User, or null: everyone the head paid or received from. */
  userName: string | null
  fromDate?: string
  toDate?: string
  printedAt: string
  /** The cash history table's shown columns, in order. */
  columns: readonly { key: string | number | symbol; label: string }[]
  paid: readonly CashTxnHistoryRow[]
  received: readonly CashTxnHistoryRow[]
}>()

const sections = computed(() =>
  (['out', 'in'] as CashHistoryDirection[]).map((direction) => {
    const rows = direction === 'out' ? props.paid : props.received
    const columns = cashPrintColumns(props.columns, direction)
    const amountAt = columns.findIndex((column) => column.key === 'amount')
    return {
      direction,
      title: SECTION_TITLES[direction],
      rows,
      columns,
      // Total under Amount; its label spans the columns before it (the party
      // column always comes first or after Date, so Amount is rarely first).
      amountAt,
      total: formatPrintAmount(cashPrintTotal(rows)),
    }
  }),
)

const parties = computed(() =>
  props.userName ? `${props.headName} and ${props.userName}` : `${props.headName}, every user`,
)
const dateRange = computed(() => cashPrintDateRange(props.fromDate, props.toDate))
const entries = (n: number) => (n === 1 ? '1 entry' : `${n} entries`)
</script>

<template>
  <Teleport to="body">
    <div class="cash-history-print" data-testid="cash-history-print">
      <section
        v-for="section in sections"
        :key="section.direction"
        class="chp-section"
        :data-testid="`cash-print-${section.direction}`"
      >
        <header class="chp-header">
          <p class="chp-company">{{ companyName }}</p>
          <h1 class="chp-title">Cash history: {{ section.title }}</h1>
          <p class="chp-meta">{{ parties }} · {{ dateRange }} · {{ entries(section.rows.length) }}</p>
          <p class="chp-meta">Printed {{ printedAt }}</p>
        </header>

        <table>
          <thead>
            <tr>
              <th v-for="column in section.columns" :key="column.key" :class="{ 'chp-num': column.numeric }">
                {{ column.label }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!section.rows.length">
              <td :colspan="section.columns.length" class="chp-empty">No {{ section.title.toLowerCase() }} lines.</td>
            </tr>
            <tr v-for="row in section.rows" :key="row.txn_id">
              <td v-for="column in section.columns" :key="column.key" :class="{ 'chp-num': column.numeric }">
                {{ column.text(row) }}
              </td>
            </tr>
          </tbody>
          <tfoot>
            <!-- The total under Amount; with Amount hidden (or first), on a line of its own. -->
            <tr v-if="section.amountAt > 0">
              <td :colspan="section.amountAt" class="chp-total-label">
                Total {{ section.title }}
              </td>
              <td class="chp-num chp-total">{{ section.total }}</td>
              <td v-if="section.columns.length - section.amountAt - 1 > 0" :colspan="section.columns.length - section.amountAt - 1" />
            </tr>
            <tr v-else>
              <td :colspan="section.columns.length" class="chp-total-label">
                Total {{ section.title }}: {{ section.total }}
              </td>
            </tr>
          </tfoot>
        </table>
      </section>
    </div>
  </Teleport>
</template>

<!--
  Not scoped: the print rule has to reach <body>'s other children. Everything
  else is namespaced under .cash-history-print. A named @page keeps the A4
  size and margins to this print (the thermal receipt keeps its own).
-->
<style>
.cash-history-print {
  display: none;
}

@page cash-history {
  size: A4 portrait;
  margin: 12mm;
}

@media print {
  body.printing-cash-history > *:not(.cash-history-print) {
    display: none !important;
  }

  body.printing-cash-history > .cash-history-print {
    display: block !important;
    page: cash-history;
    color: #000;
    font-size: 10.5px;
  }

  /* The thermal receipt (ThermalPrintModal, loaded on this page) hides
     `body *` on every print; this print shows itself again. */
  body.printing-cash-history > .cash-history-print,
  body.printing-cash-history > .cash-history-print * {
    visibility: visible !important;
  }
}

.cash-history-print .chp-section + .chp-section {
  break-before: page;
}

.cash-history-print .chp-header {
  margin-bottom: 8px;
}

.cash-history-print .chp-company {
  margin: 0;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.cash-history-print .chp-title {
  margin: 2px 0 4px;
  font-size: 15px;
  font-weight: 700;
}

.cash-history-print .chp-meta {
  margin: 0;
  font-size: 10px;
}

.cash-history-print table {
  width: 100%;
  border-collapse: collapse;
}

/* Headings repeat on every page; the total prints once, at the end (a
   tfoot would otherwise repeat at the foot of every page). */
.cash-history-print thead {
  display: table-header-group;
}

.cash-history-print tfoot {
  display: table-row-group;
}

.cash-history-print tr {
  break-inside: avoid;
}

.cash-history-print th,
.cash-history-print td {
  border: 1px solid #999;
  padding: 3px 5px;
  text-align: left;
  vertical-align: top;
}

.cash-history-print th {
  background: #eee;
  font-weight: 600;
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}

.cash-history-print .chp-num {
  text-align: right;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

.cash-history-print .chp-empty {
  text-align: center;
  font-style: italic;
}

.cash-history-print .chp-total-label,
.cash-history-print .chp-total {
  font-weight: 700;
}

.cash-history-print .chp-total-label {
  text-align: right;
}
</style>
