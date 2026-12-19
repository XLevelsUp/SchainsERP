<script setup lang="ts">
import { computed, useId } from 'vue'
import { Minus, Plus } from 'lucide-vue-next'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import { sourceTypeOptions } from '@/lib/cashTxnOptions'
import { amountSourcesMatch, amountSourcesTotal, emptyAmountSource, withSource } from '@/lib/amountSources'
import type { CashToGoldAmountSourceInput, CashTxnSourceType } from '@/types'

/*
|--------------------------------------------------------------------------
| "Amount Sources", as the legacy gold dialogs draw it (2026-12-19)
|--------------------------------------------------------------------------
| A table: remove (−), S.No., Source, Bank (only a Bank row takes one),
| Amount; add (+) under it, with the rows' total against Total Cash. Same
| look as Purchase Gold's table. First used by Gold To Cash. Errors use the
| API's keys: amount_sources.{i}.amount / .bank_id, amount_sources_total.
|--------------------------------------------------------------------------
*/

const props = withDefaults(
  defineProps<{
    bankOptions: { value: number; label: string }[]
    reloadBanks?: () => unknown
    errors?: Record<string, string>
    totalCash: number | null
  }>(),
  { reloadBanks: undefined, errors: () => ({}) },
)

const sources = defineModel<CashToGoldAmountSourceInput[]>({ required: true })

const headingId = useId()
const total = computed(() => amountSourcesTotal(sources.value))
const matches = computed(() => amountSourcesMatch(sources.value, props.totalCash))

function update(index: number, row: CashToGoldAmountSourceInput) {
  sources.value = sources.value.map((s, i) => (i === index ? row : s))
}
function add() {
  sources.value = [...sources.value, emptyAmountSource()]
}
function remove(index: number) {
  sources.value = sources.value.filter((_, i) => i !== index)
}
</script>

<template>
  <section :aria-labelledby="headingId">
    <h3 :id="headingId" class="mb-2 text-base font-medium text-slate-900">Amount Sources</h3>
    <div class="overflow-x-auto rounded-lg border border-slate-200">
      <table class="w-full min-w-[36rem] text-sm" data-testid="amount-sources">
        <thead class="bg-slate-50 text-left text-xs font-semibold text-slate-600">
          <tr>
            <th class="w-12 px-3 py-2"><span class="sr-only">Remove</span></th>
            <th class="w-16 px-3 py-2">S.No.</th>
            <th class="px-3 py-2">Source</th>
            <th class="px-3 py-2">Bank</th>
            <th class="px-3 py-2">Amount</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <tr v-for="(source, index) in sources" :key="index" class="align-top">
            <td class="px-3 py-2">
              <button
                type="button"
                class="inline-flex h-7 w-7 items-center justify-center rounded-md bg-red-600 text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-40"
                :aria-label="`Remove source ${index + 1}`"
                :disabled="sources.length === 1"
                @click="remove(index)"
              >
                <Minus class="h-4 w-4" />
              </button>
            </td>
            <td class="px-3 py-2 pt-3 tabular-nums text-slate-700">{{ index + 1 }}</td>
            <td class="relative px-3 py-2">
              <label :for="`source_${index}`" class="sr-only">Source, row {{ index + 1 }}</label>
              <BaseSelect
                :id="`source_${index}`"
                :model-value="source.source"
                size="sm"
                :options="sourceTypeOptions"
                clear-to="CASH_ON_HAND"
                @update:model-value="(v) => update(index, withSource(source, v as CashTxnSourceType))"
              />
            </td>
            <td class="relative px-3 py-2">
              <label :for="`source_bank_${index}`" class="sr-only">Bank, row {{ index + 1 }}</label>
              <BaseSelect
                :id="`source_bank_${index}`"
                :model-value="source.source === 'BANK' ? source.bank_id : null"
                size="sm"
                placeholder="Choose Bank"
                :options="bankOptions"
                :reload="reloadBanks"
                :disabled="source.source !== 'BANK'"
                :error="errors[`amount_sources.${index}.bank_id`]"
                @update:model-value="(v) => update(index, { ...source, bank_id: v as number | null })"
              />
            </td>
            <td class="px-3 py-2">
              <BaseInput
                :id="`source_amount_${index}`"
                :model-value="source.amount === null ? '' : String(source.amount)"
                type="number"
                step="0.001"
                size="sm"
                :aria-label="`Amount, row ${index + 1}`"
                :error="errors[`amount_sources.${index}.amount`]"
                @update:model-value="(v) => update(index, { ...source, amount: v === '' ? null : Number(v) })"
              />
            </td>
          </tr>
        </tbody>
        <tfoot class="border-t border-slate-200 bg-slate-50">
          <tr>
            <td class="px-3 py-2">
              <button
                type="button"
                class="inline-flex h-7 w-7 items-center justify-center rounded-md bg-emerald-700 text-white hover:bg-emerald-800"
                aria-label="Add source"
                @click="add"
              >
                <Plus class="h-4 w-4" />
              </button>
            </td>
            <!-- The sources must add up to Total Cash (checked on Save). -->
            <td
              colspan="4"
              class="px-3 py-2 text-right text-xs tabular-nums"
              :class="matches ? 'text-emerald-700' : 'text-amber-700'"
              data-testid="amount-sources-total"
            >
              Sources total {{ total.toFixed(2) }} of Total Cash {{ (totalCash ?? 0).toFixed(2) }}
            </td>
          </tr>
        </tfoot>
      </table>
    </div>
    <p v-if="errors.amount_sources_total" class="mt-2 text-sm text-red-600">
      {{ errors.amount_sources_total }}
    </p>
  </section>
</template>
