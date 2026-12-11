<script setup lang="ts">
import { useCompactPage } from '@/lib/density'
import { onMounted } from 'vue'
import { Download, RefreshCw } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BalanceSheet from '@/components/company/BalanceSheet.vue'
import CompanyLocked from '@/components/company/CompanyLocked.vue'
import SpecialPasswordDialog from '@/admin/components/SpecialPasswordDialog.vue'
import { specialPasswordMessage, useCompanyLoad } from '@/lib/companyPassword'
import { balanceSheetCsv, balanceSheetTableColumns, downloadCsv, type BalanceSheetColumns } from '@/lib/rolesHistory'
import { useTableColumns } from '@/lib/useTableColumns'
import type { CompanySheetSource } from '@/lib/reportSources'
import type { BalanceSheet as Sheet } from '@/types'

/*
| A company group page that is one role's balance sheet with no filters
| (Customers, Employees, 2026-12-02): the header with Refresh / Export,
| the locked state, the sheet, and the special password on every load
| (opening, Refresh, Export). Each page passes its columns and decimals.
*/
const props = defineProps<{
  title: string
  description: string
  columns: BalanceSheetColumns
  testPrefix: string
  fileName: string
  source: CompanySheetSource
  isConsole: boolean
  places?: number
  percentPlaces?: number
}>()

// The user's columns (2026-12-08), one setup per page (company-customers, …).
const table = useTableColumns(`company-${props.title.toLowerCase()}`, () => balanceSheetTableColumns(props.columns))

const { result, isLoading, loadError, prompt, promptError, requestLoad, confirm, cancel } = useCompanyLoad<Sheet>({
  fetch: (specialPassword) => props.source.fetch(specialPassword),
  onLoaded: (data, exportAfter) => {
    if (exportAfter) downloadCsv(balanceSheetCsv(data, props.columns, table.customKeys), props.fileName)
  },
})

onMounted(() => requestLoad())

// Compact density (2026-12-11): small controls, tight spacing (lib/density.ts).
useCompactPage()
</script>

<template>
  <div>
    <PageHeader :title="title" :description="description">
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="requestLoad()">Refresh</BaseButton>
        <BaseButton :icon="Download" :disabled="!result || isLoading" @click="requestLoad(true)">Export</BaseButton>
      </template>
    </PageHeader>

    <p v-if="loadError" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
      {{ loadError }}
    </p>

    <CompanyLocked v-if="!result" :page-title="title" :loading="isLoading" :prompting="!!prompt" @ask="requestLoad()" />
    <BalanceSheet
      v-else
      :sheet="result"
      :title="title"
      :columns="columns"
      :table="table"
      :test-prefix="testPrefix"
      :refreshing="isLoading"
      :places="places"
      :percent-places="percentPlaces"
    />

    <SpecialPasswordDialog
      v-if="prompt"
      :title="title"
      :message="specialPasswordMessage(title, isConsole)"
      :confirm-label="prompt.exportAfter ? 'Load & export' : 'Load'"
      :submitting="isLoading"
      :error="promptError"
      @confirm="confirm"
      @cancel="cancel"
    />
  </div>
</template>
