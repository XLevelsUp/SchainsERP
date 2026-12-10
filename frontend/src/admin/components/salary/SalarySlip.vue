<script setup lang="ts">
import { computed } from 'vue'
import { amountInWords } from '@/lib/amountInWords'
import { formatDateOnly } from '@/lib/date'
import { calendarDays, formatRupees } from '@/lib/salary'
import type { SalaryDetail } from '@/types'

/*
| The salary slip Salary Details' Print button prints (2026-12-10): one pay
| period. Hidden on screen; shown alone while <body> has `printing-salary-slip`
| (set by the page around window.print(), like the stock receipt slip).
*/
const props = defineProps<{ slip: SalaryDetail; companyName: string }>()

const days = computed(() => calendarDays(props.slip.from_date, props.slip.to_date))
const words = computed(() => amountInWords(props.slip.total_salary))
</script>

<template>
  <div class="salary-slip-print-root hidden" aria-hidden="true">
    <h1 class="ss-company">{{ companyName }}</h1>
    <h2 class="ss-title">Salary Slip</h2>
    <table>
      <tbody>
        <tr><th>Employee</th><td>{{ slip.employee_name ?? '—' }}</td></tr>
        <tr><th>Salary type</th><td>{{ slip.salary_type ?? '—' }}</td></tr>
        <tr><th>Period</th><td>{{ formatDateOnly(slip.from_date) }} to {{ formatDateOnly(slip.to_date) }}</td></tr>
        <tr><th>Days in period</th><td class="ss-num">{{ days ?? '—' }}</td></tr>
        <tr><th>Leave days</th><td class="ss-num">{{ slip.leave_days }}</td></tr>
        <tr><th>Working days</th><td class="ss-num">{{ slip.working_days }}</td></tr>
        <tr><th>Per day salary</th><td class="ss-num">₹{{ formatRupees(slip.per_day_salary) }}</td></tr>
        <tr class="ss-total"><th>Total salary</th><td class="ss-num">₹{{ formatRupees(slip.total_salary) }}</td></tr>
      </tbody>
    </table>
    <p class="ss-formula">{{ slip.working_days }} × ₹{{ formatRupees(slip.per_day_salary) }} = ₹{{ formatRupees(slip.total_salary) }}</p>
    <p v-if="words" class="ss-words">{{ words }}</p>
    <p class="ss-note">Sundays are paid days.</p>
    <div class="ss-signatures">
      <span>Employee signature</span>
      <span>Authorised signature</span>
    </div>
  </div>
</template>

<!--
  Not scoped: the @media print rule has to reach `body *` to hide the rest
  of the console, as StockReceiptSlip does.
-->
<style>
.salary-slip-print-root {
  color: #000;
  font-size: 12px;
  width: 5.5in;
}

.salary-slip-print-root .ss-company {
  text-align: center;
  font-size: 16px;
  font-weight: 700;
}

.salary-slip-print-root .ss-title {
  text-align: center;
  font-size: 13px;
  font-weight: 600;
  text-transform: uppercase;
  margin: 2px 0 10px;
}

.salary-slip-print-root table {
  border-collapse: collapse;
  width: 100%;
}

.salary-slip-print-root th,
.salary-slip-print-root td {
  border: 1px solid #000;
  padding: 4px 6px;
  text-align: left;
}

.salary-slip-print-root th {
  width: 40%;
  font-weight: 600;
}

.salary-slip-print-root .ss-num {
  text-align: right;
  font-variant-numeric: tabular-nums;
}

.salary-slip-print-root .ss-total th,
.salary-slip-print-root .ss-total td {
  font-weight: 700;
}

.salary-slip-print-root .ss-formula,
.salary-slip-print-root .ss-words,
.salary-slip-print-root .ss-note {
  margin-top: 6px;
}

.salary-slip-print-root .ss-signatures {
  display: flex;
  justify-content: space-between;
  margin-top: 48px;
}

@media print {
  body.printing-salary-slip * {
    visibility: hidden;
  }

  body.printing-salary-slip .salary-slip-print-root,
  body.printing-salary-slip .salary-slip-print-root * {
    visibility: visible;
  }

  body.printing-salary-slip .salary-slip-print-root {
    display: block;
    position: fixed;
    inset: 0;
    margin: 0.4in;
  }
}
</style>
