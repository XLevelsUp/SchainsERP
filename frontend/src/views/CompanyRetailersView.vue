<script setup lang="ts">
import CompanySheetPage from '@/components/company/CompanySheetPage.vue'
import { retailersReportApi } from '@/lib/rolesHistory'
import type { RetailersSource } from '@/lib/reportSources'

/*
|--------------------------------------------------------------------------
| Retailers (company group) — GET /stock/reports/retailers (app, heads
| only), /admin/reports/retailers (console), 2026-12-02
|--------------------------------------------------------------------------
| The legacy "Retailers" screen: every PURCHASE-role user's balance (active
| or switched off), OUT / IN tables split by the purity sign, sorted by
| purity, and the OUT / TOTAL / IN summary (Purity, Cash Total) above and
| below. Columns: Name & Phone, Purity, Cash Total (the cash balance only),
| Date. No filters. Every load needs the special password. The console
| passes its own `source`.
|--------------------------------------------------------------------------
*/
const props = defineProps<{ source?: RetailersSource }>()
</script>

<template>
  <CompanySheetPage
    title="Retailers"
    description="Every retailer's gold and cash balance: who holds our gold (OUT) and whom we owe (IN)."
    :columns="{ withoutGrams: true, withPhone: true, withCash: true }"
    test-prefix="rt"
    file-name="retailers.csv"
    :source="props.source ?? { fetch: retailersReportApi.get }"
    :is-console="!!props.source"
  />
</template>
