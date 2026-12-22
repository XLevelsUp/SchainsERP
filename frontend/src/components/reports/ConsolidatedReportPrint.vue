<script setup lang="ts">
import { computed } from 'vue'
import {
  cellText,
  chronological,
  figure,
  netTotals,
  numbered,
  type ConsolidatedListRow,
  type ConsolidatedSectionData,
} from '@/lib/consolidated'
import { cashPrintDateRange } from '@/lib/cashHistoryPrint'

/*
| The Consolidated Reports' three documents (2026-12-22, lib/consolidated.ts):
|  - nihaa:    one list, OUT black and IN red, with OB / CB (portrait).
|  - customer: OUT on the left, IN on the right, oldest first (landscape).
|  - screen:   Print: the Out table, the In table and the totals (landscape;
|              one under the other, as side by side they'd be unreadable).
| In the console each head starts on a new page.
|
| Print-only: teleported to <body>, shown only while <body> carries
| `printing-consolidated` (the page sets it around window.print()).
*/

export type ConsolidatedPrintKind = 'nihaa' | 'customer' | 'screen'

const props = defineProps<{
  kind: ConsolidatedPrintKind
  companyName: string
  /** The picked user, or null for everyone. */
  userName: string | null
  fromDate?: string
  toDate?: string
  printedAt: string
  sections: readonly ConsolidatedSectionData[]
  /** Print only: the tables' shown columns. */
  columns: readonly { key: PropertyKey; label: string; align?: 'left' | 'right' }[]
}>()

const TITLES: Record<ConsolidatedPrintKind, string> = {
  nihaa: 'Nihaa Customer Report',
  customer: 'Customer Report',
  screen: 'Consolidated Reports',
}

const NIHAA_HEADINGS = ['Date', 'Item Name', 'Issue & Received', 'Grams', 'Touch', 'Purity', 'OB', 'CB']

// One side of the Customer Report; the balances sit between the two sides.
const SIDE: { key: keyof ConsolidatedListRow; label: string }[] = [
  { key: 'added_at', label: 'Added At' },
  { key: 'item_name', label: 'Item Name' },
  { key: 'no_of_pcs', label: 'Pcs' },
  { key: 'grams', label: 'Grams/ Category' },
  { key: 'touch', label: 'Touch/ Source' },
  { key: 'waste_value', label: 'Wastage/ Cash' },
  { key: 'purity', label: 'Purity/ Type' },
  { key: 'remarks', label: 'Remarks' },
]
const CUSTOMER_HEADINGS = [...SIDE.map((c) => c.label), 'Opening Balance', 'Closing Balance', ...SIDE.map((c) => c.label)]

const shown = computed(() => props.columns.filter((column) => column.key !== 'print'))
const dateRange = computed(() => cashPrintDateRange(props.fromDate, props.toDate))

const documents = computed(() =>
  props.sections.map((section) => {
    const { out, in: into } = section.summary
    return {
      headName: section.headName,
      lines: props.kind === 'screen'
        ? []
        : chronological(section).map(({ direction, row }) => ({ direction, row: { ...row, sno: 0, print: null } as ConsolidatedListRow })),
      tables: props.kind === 'screen'
        ? [{ title: 'Out', rows: numbered(section.out) }, { title: 'In', rows: numbered(section.in) }]
        : [],
      totals: [
        { title: 'OUT', totals: out },
        { title: 'TOTAL', totals: netTotals(out, into) },
        { title: 'IN', totals: into },
      ],
    }
  }),
)
</script>

<template>
  <Teleport to="body">
    <div class="consolidated-print" :class="`crp-${kind}`" data-testid="consolidated-print">
      <section v-for="(doc, index) in documents" :key="index" class="crp-section">
        <header>
          <div>
            <p class="crp-company">{{ companyName }}</p>
            <h1>{{ TITLES[kind] }}</h1>
            <p v-if="doc.headName">Head : {{ doc.headName }}</p>
            <p>Name : {{ userName ?? 'All users' }}</p>
            <p>{{ dateRange }} · Printed {{ printedAt }}</p>
          </div>
          <div v-if="kind === 'nihaa'" class="crp-legend">
            <p>OUT</p>
            <p class="crp-in">IN</p>
          </div>
        </header>

        <table v-if="kind === 'nihaa'">
          <thead>
            <tr><th v-for="heading in NIHAA_HEADINGS" :key="heading">{{ heading }}</th></tr>
          </thead>
          <tbody>
            <tr v-for="(line, i) in doc.lines" :key="i" :class="{ 'crp-in': line.direction === 'in' }">
              <td>{{ cellText(line.row, 'added_at') }}</td>
              <td>{{ cellText(line.row, 'item_name') }}</td>
              <td>{{ line.row.given_by_name ?? '—' }} &lt;=&gt; {{ line.row.given_to_name ?? '—' }}</td>
              <td class="crp-num">{{ figure(line.row.grams) }}</td>
              <td class="crp-num">{{ figure(line.row.touch) }}</td>
              <td class="crp-num">{{ figure(line.row.purity) }}</td>
              <td class="crp-num crp-strong">{{ figure(line.row.ob_purity) || '—' }}</td>
              <td class="crp-num crp-strong">{{ figure(line.row.cb_purity) || '—' }}</td>
            </tr>
            <tr v-if="!doc.lines.length"><td :colspan="NIHAA_HEADINGS.length">No entries.</td></tr>
          </tbody>
        </table>

        <table v-else-if="kind === 'customer'">
          <thead>
            <tr><th v-for="(heading, i) in CUSTOMER_HEADINGS" :key="i">{{ heading }}</th></tr>
          </thead>
          <tbody>
            <tr v-for="(line, i) in doc.lines" :key="i">
              <td v-for="column in SIDE" :key="`out-${column.key}`">{{ line.direction === 'out' ? cellText(line.row, column.key) : '' }}</td>
              <td class="crp-num crp-strong">{{ figure(line.row.ob_purity) || '—' }}</td>
              <td class="crp-num crp-strong">{{ figure(line.row.cb_purity) || '—' }}</td>
              <td v-for="column in SIDE" :key="`in-${column.key}`">{{ line.direction === 'in' ? cellText(line.row, column.key) : '' }}</td>
            </tr>
            <tr v-if="!doc.lines.length"><td :colspan="CUSTOMER_HEADINGS.length">No entries.</td></tr>
          </tbody>
        </table>

        <template v-else>
          <template v-for="table in doc.tables" :key="table.title">
            <h2>{{ table.title }} :</h2>
            <table>
              <thead>
                <tr><th v-for="column in shown" :key="String(column.key)">{{ column.label }}</th></tr>
              </thead>
              <tbody>
                <tr v-for="row in table.rows" :key="row.sno">
                  <td v-for="column in shown" :key="String(column.key)" :class="{ 'crp-num': column.align === 'right' }">
                    {{ cellText(row, String(column.key)) }}
                  </td>
                </tr>
                <tr v-if="!table.rows.length"><td :colspan="shown.length">No {{ table.title }} entries.</td></tr>
              </tbody>
            </table>
          </template>
          <div class="crp-totals">
            <div v-for="block in doc.totals" :key="block.title">
              <p class="crp-strong">{{ block.title }}</p>
              <p>Grams : {{ figure(block.totals.grams) }}</p>
              <p>Purity : {{ figure(block.totals.purity) }}</p>
              <p>Wastage : {{ figure(block.totals.wastage) }}</p>
            </div>
          </div>
        </template>
      </section>
    </div>
  </Teleport>
</template>

<!--
  Not scoped: the print rule has to reach <body>'s other children. Everything
  else is namespaced under .consolidated-print, as CashHistoryPrint does.
-->
<style>
.consolidated-print {
  display: none;
}

@page consolidated-portrait {
  size: A4 portrait;
  margin: 10mm;
}

@page consolidated-landscape {
  size: A4 landscape;
  margin: 8mm;
}

@media print {
  body.printing-consolidated > *:not(.consolidated-print) {
    display: none !important;
  }

  body.printing-consolidated > .consolidated-print {
    display: block !important;
    page: consolidated-landscape;
    color: #000;
    font-size: 8.5px;
  }

  body.printing-consolidated > .consolidated-print.crp-nihaa {
    page: consolidated-portrait;
    font-size: 10px;
  }

  /* ThermalPrintModal hides `body *` on every print once it's loaded. */
  body.printing-consolidated > .consolidated-print,
  body.printing-consolidated > .consolidated-print * {
    visibility: visible !important;
  }
}

.consolidated-print .crp-section + .crp-section {
  break-before: page;
}

.consolidated-print header {
  display: flex;
  justify-content: space-between;
  margin-bottom: 8px;
}

.consolidated-print .crp-company {
  font-size: 13px;
  font-weight: 700;
}

.consolidated-print h1 {
  font-size: 12px;
  font-weight: 700;
}

.consolidated-print h2 {
  margin: 8px 0 3px;
  font-size: 11px;
  font-weight: 700;
}

.consolidated-print .crp-legend {
  align-self: flex-start;
  min-width: 90px;
  border: 1px solid #000;
  padding: 2px 5px;
}

.consolidated-print .crp-in {
  color: #e00000;
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}

.consolidated-print table {
  width: 100%;
  border-collapse: collapse;
}

.consolidated-print thead {
  display: table-header-group;
}

.consolidated-print tr {
  break-inside: avoid;
}

.consolidated-print th,
.consolidated-print td {
  border: 1px solid #000;
  padding: 2px 3px;
  text-align: left;
  vertical-align: middle;
  overflow-wrap: anywhere;
}

.consolidated-print th {
  text-align: center;
  font-weight: 700;
  overflow-wrap: normal;
}

.consolidated-print td.crp-num {
  text-align: right;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

.consolidated-print .crp-strong {
  font-weight: 700;
}

.consolidated-print .crp-totals {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  margin-top: 12px;
  text-align: center;
  font-size: 11px;
  break-inside: avoid;
}
</style>
