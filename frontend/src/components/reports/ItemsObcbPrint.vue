<script setup lang="ts">
import { computed } from 'vue'
import { cashPrintDateRange } from '@/lib/cashHistoryPrint'
import { totalRow } from '@/lib/columnPrefs'
import {
  cellText,
  ITEMS_OBCB_TOTAL_KEYS,
  numbered,
  obcbFigure,
  obcbTotals,
  reportHeading,
  type ItemsObcbListRow,
} from '@/lib/itemsObcb'
import type { ItemsObcbRow } from '@/types'

/*
| Items OB & CB's Print (2026-12-22, lib/itemsObcb.ts): every matching row,
| the shown columns in their order, the Total row (Grams, Purity of every
| printed row) above the headings as on the legacy PDF. A4 landscape; in the
| console each head starts on a new page.
|
| Print-only: teleported to <body>, shown only while <body> carries
| `printing-items-obcb` (the page sets it around window.print()).
*/

export interface ItemsObcbPrintSection {
  headName: string | null
  who: string | null
  rows: ItemsObcbRow[]
}

const props = defineProps<{
  companyName: string
  itemName: string | null
  fromDate?: string
  toDate?: string
  printedAt: string
  sections: readonly ItemsObcbPrintSection[]
  columns: readonly { key: PropertyKey; label: string; align?: 'left' | 'right' }[]
}>()

const dateRange = computed(() => cashPrintDateRange(props.fromDate, props.toDate))
const totalCells = computed(() => totalRow([...props.columns], [...ITEMS_OBCB_TOTAL_KEYS]))

const documents = computed(() =>
  props.sections.map((section) => {
    const totals = obcbTotals(section.rows)
    return {
      headName: section.headName,
      heading: reportHeading(section.who, props.itemName),
      rows: numbered(section.rows),
      total: (key: string) => (key === 'grams' || key === 'purity' ? obcbFigure(totals[key]) : ''),
    }
  }),
)

const text = (row: ItemsObcbListRow, key: PropertyKey) => cellText(row, String(key))
</script>

<template>
  <Teleport to="body">
    <div class="items-obcb-print" data-testid="items-obcb-print">
      <section v-for="(doc, index) in documents" :key="index" class="iop-section">
        <header>
          <p class="iop-company">{{ companyName }}</p>
          <h1>{{ doc.heading }}</h1>
          <p v-if="doc.headName">Head : {{ doc.headName }}</p>
          <p>{{ dateRange }} · Total: {{ doc.rows.length }} · Printed {{ printedAt }}</p>
        </header>
        <table>
          <thead>
            <tr>
              <td v-for="cell in totalCells" :key="cell.key || 'label'" :colspan="cell.span" class="iop-num iop-strong">
                <template v-if="cell.label">Total<template v-if="cell.key"> {{ doc.total(cell.key) }}</template></template>
                <template v-else>{{ doc.total(cell.key) }}</template>
              </td>
            </tr>
            <tr><th v-for="column in columns" :key="String(column.key)">{{ column.label }}</th></tr>
          </thead>
          <tbody>
            <tr v-for="row in doc.rows" :key="row.sno">
              <td v-for="column in columns" :key="String(column.key)" :class="{ 'iop-num': column.align === 'right' }">
                {{ text(row, column.key) }}
              </td>
            </tr>
            <tr v-if="!doc.rows.length"><td :colspan="columns.length">No stock movements.</td></tr>
          </tbody>
        </table>
      </section>
    </div>
  </Teleport>
</template>

<!--
  Not scoped: the print rule has to reach <body>'s other children. Everything
  else is namespaced under .items-obcb-print, as ConsolidatedReportPrint does.
-->
<style>
.items-obcb-print {
  display: none;
}

@page items-obcb-landscape {
  size: A4 landscape;
  margin: 8mm;
}

@media print {
  body.printing-items-obcb > *:not(.items-obcb-print) {
    display: none !important;
  }

  body.printing-items-obcb > .items-obcb-print {
    display: block !important;
    page: items-obcb-landscape;
    color: #000;
    font-size: 8.5px;
  }

  /* ThermalPrintModal hides `body *` on every print once it's loaded. */
  body.printing-items-obcb > .items-obcb-print,
  body.printing-items-obcb > .items-obcb-print * {
    visibility: visible !important;
  }
}

.items-obcb-print .iop-section + .iop-section {
  break-before: page;
}

.items-obcb-print header {
  margin-bottom: 8px;
}

.items-obcb-print .iop-company {
  font-size: 13px;
  font-weight: 700;
}

.items-obcb-print h1 {
  font-size: 12px;
  font-weight: 700;
}

.items-obcb-print table {
  width: 100%;
  border-collapse: collapse;
}

.items-obcb-print thead {
  display: table-header-group;
}

.items-obcb-print tr {
  break-inside: avoid;
}

.items-obcb-print th,
.items-obcb-print td {
  border: 1px solid #000;
  padding: 2px 3px;
  text-align: left;
  vertical-align: middle;
  overflow-wrap: anywhere;
}

.items-obcb-print th {
  text-align: center;
  font-weight: 700;
  overflow-wrap: normal;
}

.items-obcb-print td.iop-num {
  text-align: right;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

.items-obcb-print .iop-strong {
  font-weight: 700;
}
</style>
