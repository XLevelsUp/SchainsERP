<script setup lang="ts">
import CompanySheetPage from '@/components/company/CompanySheetPage.vue'
import { employeesReportApi } from '@/lib/rolesHistory'
import type { EmployeesSource } from '@/lib/reportSources'

/*
|--------------------------------------------------------------------------
| Employees (company group) — GET /stock/reports/employees (app, heads
| only), /admin/reports/employees (console), 2026-12-02
|--------------------------------------------------------------------------
| The legacy "Employees" screen: the EMPLOYEE-role users' balance, active
| or switched off (in the app only the signed-in head's mapped ones, in the
| console every one; 2026-12-23), OUT / IN tables and the OUT / TOTAL / IN summary above
| and below. Columns: Name, Grams, Purity (up to 4 decimals), Per(%) (1
| decimal, from the 3-decimal values), Date. Pink rows are outside vendors.
| No filters. Every load needs the special password. The console passes
| its own `source`.
|--------------------------------------------------------------------------
*/
const props = defineProps<{ source?: EmployeesSource }>()
</script>

<template>
  <CompanySheetPage
    title="Employees"
    :description="
      props.source
        ? 'Every employee\'s gold balance: who holds our gold (OUT) and whom we owe (IN).'
        : 'Your mapped employees\' gold balance: who holds our gold (OUT) and whom we owe (IN).'
    "
    :columns="{ withPercent: true, withVendor: true }"
    test-prefix="em"
    file-name="employees.csv"
    :source="props.source ?? { fetch: employeesReportApi.get }"
    :is-console="!!props.source"
    :places="4"
    :percent-places="1"
  />
</template>
