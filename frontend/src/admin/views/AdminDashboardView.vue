<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { RouterLink } from 'vue-router'
import { Coins, RefreshCw, UsersRound, Wallet } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseCard from '@/components/ui/BaseCard.vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import DataTable from '@/components/ui/DataTable.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import CompanyLocked from '@/components/company/CompanyLocked.vue'
import DashboardTile from '@/components/dashboard/DashboardTile.vue'
import TodayTiles from '@/components/dashboard/TodayTiles.vue'
import ActivityFeed from '@/components/dashboard/ActivityFeed.vue'
import DailyTrendCharts from '@/components/dashboard/DailyTrendCharts.vue'
import ItemBalanceCard from '@/components/dashboard/ItemBalanceCard.vue'
import DivergingBarList from '@/components/charts/DivergingBarList.vue'
import PieChart from '@/components/charts/PieChart.vue'
import SpecialPasswordDialog from '../components/SpecialPasswordDialog.vue'
import { adminApi } from '../lib/adminApi'
import { specialPasswordMessage, useCompanyLoad } from '@/lib/companyPassword'
import { createConsoleDashboardApi, formatCash, formatGrams } from '@/lib/dashboard'
import { formatShare, pieLayout } from '@/lib/charts'
import { formatDateOnly } from '@/lib/date'
import { useCompactPage } from '@/lib/density'
import { useTableColumns } from '@/lib/useTableColumns'
import type { ConsoleDashboard, DataTableColumn } from '@/types'

/*
|--------------------------------------------------------------------------
| Dashboard (2026-12-16), the console's first menu item.
|--------------------------------------------------------------------------
| GET /admin/dashboard, with the special password on every load (agreed),
| as the company pages: useCompanyLoad, CompanyLocked. The admin holds no
| gold or cash, so the figures are the heads':
|  - Heads' gold / Heads' cash and the Heads' balances table: each head's
|    Head Stocks (live) totals, cash and RTGS;
|  - Today's stock / Today's cash: One Day Action's totals for today,
|    across every head;
|  - Users by role: every role but ADMIN, active and switched-off users;
|  - Recent activity: everyone's latest system log entries.
| Charts (2026-12-16): the last 7 days' bars across every head, Gold by
| item for all heads (a pie, Purity | Grams), purity per head as bars
| around zero above the Heads' balances table (its figures), and a pie of
| users per role beside the role list.
|--------------------------------------------------------------------------
*/

const PAGE_TITLE = 'Dashboard'

useCompactPage()

const dashboardApi = createConsoleDashboardApi(adminApi)

const { result, isLoading, loadError, prompt, promptError, requestLoad, confirm, cancel } =
  useCompanyLoad<ConsoleDashboard>({ fetch: (password) => dashboardApi.get(password) })

onMounted(() => requestLoad())

interface HeadRow {
  user_id: number
  name: string
  is_active: boolean
  grams: number
  purity: number
  cash: number
  rtgs: number
}

const headRows = computed<HeadRow[]>(() =>
  (result.value?.heads ?? []).map((h) => ({
    user_id: h.user_id,
    name: h.name,
    is_active: h.is_active,
    grams: h.totals.grams,
    purity: h.totals.purity,
    cash: h.cash,
    rtgs: h.rtgs,
  })),
)

const columns: DataTableColumn<HeadRow>[] = [
  { key: 'name', label: 'Head', locked: true },
  { key: 'is_active', label: 'Status' },
  { key: 'grams', label: 'Grams', align: 'right' },
  { key: 'purity', label: 'Purity', align: 'right' },
  { key: 'cash', label: 'Cash', align: 'right' },
  { key: 'rtgs', label: 'RTGS', align: 'right' },
]
const headColumns = useTableColumns('admin-dashboard-heads', columns)

const purityBars = computed(() => headRows.value.map((h) => ({ key: h.user_id, label: h.name, value: h.purity })))

const rolePie = computed(() =>
  pieLayout((result.value?.users_by_role ?? []).map((r) => ({ key: r.role_id, label: r.role, value: r.active + r.inactive }))),
)
const users = (v: number) => `${v} user${v === 1 ? '' : 's'}`

const userTotals = computed(() =>
  (result.value?.users_by_role ?? []).reduce(
    (sum, r) => ({ active: sum.active + r.active, inactive: sum.inactive + r.inactive }),
    { active: 0, inactive: 0 },
  ),
)

const description = computed(() =>
  result.value
    ? `Today, ${formatDateOnly(result.value.date)}: every head's balances, today's entries across all heads and the latest actions.`
    : undefined,
)
</script>

<template>
  <div>
    <PageHeader :title="PAGE_TITLE" :description="description">
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="requestLoad()">Refresh</BaseButton>
      </template>
    </PageHeader>

    <p v-if="loadError" role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-600">
      {{ loadError }}
    </p>

    <CompanyLocked v-if="!result" :page-title="PAGE_TITLE" :loading="isLoading" :prompting="!!prompt" @ask="requestLoad()" />

    <LoadingOverlay v-else :loading="isLoading">
      <div class="mb-3 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <DashboardTile
          label="Heads' gold"
          :icon="Coins"
          tone="gold"
          :value="formatGrams(result.heads_total.purity)"
          :caption="`Purity · Grams ${formatGrams(result.heads_total.grams)} · ${result.heads.length} head${result.heads.length === 1 ? '' : 's'}`"
          test-id="tile-gold"
        />
        <DashboardTile
          label="Heads' cash"
          :icon="Wallet"
          :value="formatCash(result.heads_total.cash)"
          :caption="`RTGS ${formatCash(result.heads_total.rtgs)}`"
          test-id="tile-cash"
        />
        <TodayTiles :today="result.today" :to="{ name: 'admin-one-day-action' }" />
      </div>

      <div class="mb-3 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
        <DailyTrendCharts :trend="result.trend" />
        <BaseCard data-testid="dashboard-roles">
          <div class="mb-2 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <UsersRound class="h-4 w-4 text-slate-400" aria-hidden="true" />
              <h2 class="text-sm font-semibold text-slate-900">Users by role</h2>
            </div>
            <RouterLink
              :to="{ name: 'admin-users' }"
              class="text-xs font-medium text-brand-700 hover:text-brand-600 hover:underline"
            >
              Users
            </RouterLink>
          </div>
          <p v-if="result.users_by_role.length === 0" class="py-4 text-center text-sm text-slate-500">No roles yet.</p>
          <div v-else class="mb-2 flex justify-center">
            <PieChart :layout="rolePie" :format="users" label="Users by role" :size="120" />
          </div>
          <ul v-if="result.users_by_role.length" class="divide-y divide-slate-100 text-[13px]">
            <li v-for="role in result.users_by_role" :key="role.role_id" class="flex items-center gap-2 py-1.5" data-testid="role-row">
              <span
                class="h-2.5 w-2.5 shrink-0 rounded-sm"
                :style="{ background: rolePie.colorOf.get(role.role_id) }"
                aria-hidden="true"
              />
              <span class="min-w-0 flex-1 truncate text-slate-900">{{ role.role }}</span>
              <span
                v-if="!role.role_active"
                class="inline-flex rounded-full bg-red-50 px-2 py-0.5 text-[11px] font-medium text-red-600"
                title="This role is switched off: its users can't sign in."
              >
                Inactive
              </span>
              <span class="w-10 text-right text-xs text-slate-500 tabular-nums">
                {{ rolePie.total && role.active + role.inactive ? formatShare((role.active + role.inactive) / rolePie.total) : '–' }}
              </span>
              <span class="w-16 text-right text-xs text-emerald-700 tabular-nums">{{ role.active }} active</span>
              <span class="w-20 text-right text-xs tabular-nums" :class="role.inactive ? 'text-red-600' : 'text-slate-400'">
                {{ role.inactive }} inactive
              </span>
            </li>
            <li class="flex items-center gap-2 pt-1.5 font-semibold">
              <span class="flex-1 pl-4.5 text-xs text-slate-500 uppercase">Total</span>
              <span class="w-10" />
              <span class="w-16 text-right text-xs text-emerald-700 tabular-nums">{{ userTotals.active }} active</span>
              <span class="w-20 text-right text-xs tabular-nums" :class="userTotals.inactive ? 'text-red-600' : 'text-slate-400'">
                {{ userTotals.inactive }} inactive
              </span>
            </li>
          </ul>
        </BaseCard>
      </div>

      <div class="grid grid-cols-1 items-start gap-3 lg:grid-cols-3">
        <div class="flex min-w-0 flex-col gap-3 lg:col-span-2">
          <BaseCard data-testid="dashboard-heads">
            <div class="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1">
              <h2 class="text-sm font-semibold text-slate-900">Heads' balances</h2>
              <p class="text-xs text-slate-500">
                Total: Grams
                <span class="font-figure font-semibold text-slate-900 tabular-nums">{{ formatGrams(result.heads_total.grams) }}</span>
                · Purity
                <span class="font-figure font-semibold text-gold-700 tabular-nums">{{ formatGrams(result.heads_total.purity) }}</span>
                · Cash
                <span class="font-figure font-semibold text-slate-900 tabular-nums">{{ formatCash(result.heads_total.cash) }}</span>
                · RTGS
                <span class="font-figure font-semibold text-slate-900 tabular-nums">{{ formatCash(result.heads_total.rtgs) }}</span>
              </p>
              <div class="ml-auto">
                <ColumnPicker :table="headColumns" />
              </div>
            </div>
            <div v-if="purityBars.length" class="mb-3 border-b border-slate-100 pb-3">
              <p class="mb-1.5 text-xs text-slate-500">Purity per head (below zero in red, to the left)</p>
              <DivergingBarList :rows="purityBars" :format="formatGrams" label="Purity per head" />
            </div>
            <DataTable :columns="headColumns.columns" :rows="headRows" empty-message="No heads yet.">
              <template #name="{ value }">
                <span class="font-medium text-slate-900">{{ value }}</span>
              </template>
              <template #is_active="{ value }">
                <span
                  class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium"
                  :class="value ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600'"
                >
                  {{ value ? 'Active' : 'Inactive' }}
                </span>
              </template>
              <template #grams="{ value }">
                <span class="font-figure text-slate-900 tabular-nums">{{ formatGrams(value as number) }}</span>
              </template>
              <template #purity="{ value }">
                <span class="font-figure text-gold-700 tabular-nums">{{ formatGrams(value as number) }}</span>
              </template>
              <template #cash="{ value }">
                <span class="font-figure tabular-nums">{{ formatCash(value as number) }}</span>
              </template>
              <template #rtgs="{ value }">
                <span class="font-figure tabular-nums">{{ formatCash(value as number) }}</span>
              </template>
            </DataTable>
          </BaseCard>

          <ActivityFeed :activity="result.activity" />
        </div>

        <div class="min-w-0">
          <ItemBalanceCard
            :items="result.items_total"
            :totals="{ grams: result.heads_total.grams, purity: result.heads_total.purity }"
            subtitle="All heads"
          />
        </div>
      </div>
    </LoadingOverlay>

    <SpecialPasswordDialog
      v-if="prompt"
      :title="PAGE_TITLE"
      :message="specialPasswordMessage(PAGE_TITLE, true)"
      confirm-label="Load"
      :submitting="isLoading"
      :error="promptError"
      @confirm="confirm"
      @cancel="cancel"
    />
  </div>
</template>
