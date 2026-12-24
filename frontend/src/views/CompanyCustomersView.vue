<script setup lang="ts">
import CompanySheetPage from '@/components/company/CompanySheetPage.vue'
import { customersReportApi } from '@/lib/rolesHistory'
import type { CustomersSource } from '@/lib/reportSources'

/*
|--------------------------------------------------------------------------
| Customers (company group) — GET /stock/reports/customers (app, heads
| only), /admin/reports/customers (console), 2026-12-02
|--------------------------------------------------------------------------
| The legacy "Customers" screen: the CUSTOMER-role users' balance, active
| or switched off (in the app only the signed-in head's mapped ones, in the console every
| one; 2026-12-23), OUT /
| IN tables and the OUT / TOTAL / IN summary above and below. Columns:
| Name, Grams (blank for PURITY customers), Purity, Order Wgt and Pcs.
| (the user's stored order totals), Date. No filters. Every load needs the
| special password. The console passes its own `source`.
|--------------------------------------------------------------------------
*/
const props = defineProps<{ source?: CustomersSource }>()
</script>

<template>
  <CompanySheetPage
    title="Customers"
    :description="
      props.source
        ? 'Every customer\'s gold balance: who holds our gold (OUT) and whom we owe (IN).'
        : 'Your mapped customers\' gold balance: who holds our gold (OUT) and whom we owe (IN).'
    "
    :columns="{ withOrders: true }"
    test-prefix="cu"
    file-name="customers.csv"
    :source="props.source ?? { fetch: customersReportApi.get }"
    :is-console="!!props.source"
  />
</template>
