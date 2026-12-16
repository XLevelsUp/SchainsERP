<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { Coins, RefreshCw, Wallet } from 'lucide-vue-next'
import PageHeader from '@/components/ui/PageHeader.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'
import DashboardTile from '@/components/dashboard/DashboardTile.vue'
import TodayTiles from '@/components/dashboard/TodayTiles.vue'
import ActivityFeed from '@/components/dashboard/ActivityFeed.vue'
import ItemBalanceCard from '@/components/dashboard/ItemBalanceCard.vue'
import DailyTrendCharts from '@/components/dashboard/DailyTrendCharts.vue'
import RemindersPanel from '@/components/dashboard/RemindersPanel.vue'
import { ApiError } from '@/lib/api'
import { appDashboardApi, formatCash, formatGrams } from '@/lib/dashboard'
import { formatDateOnly } from '@/lib/date'
import { useCompactPage } from '@/lib/density'
import type { AppDashboard } from '@/types'

/*
|--------------------------------------------------------------------------
| Dashboard (2026-12-16), the app's first menu item.
|--------------------------------------------------------------------------
| GET /dashboard: the signed-in user's own figures, each from its report's
| code (DashboardService), so they match:
|  - Gold balance / Cash balance and Gold by item: the Stocks page's Head
|    Stocks (live), with cash and RTGS;
|  - Today's stock / Today's cash: One Day Action's totals for today;
|  - Recent activity: the latest system log entries, everyone's for a head
|    (with a link to System Logs, heads only), anyone else's own.
| Charts (2026-12-16): the last 7 days' One Day Action totals as bars
| (stock IN / OUT grams, cash Receive / Pay), and Gold by item as a pie
| with a Purity | Grams switch. Each has its figures as a table too.
| Reminders are the user's notes (RemindersPanel, the reminders API).
|--------------------------------------------------------------------------
*/

useCompactPage()

const data = ref<AppDashboard | null>(null)
const isLoading = ref(false)
const loadError = ref('')
const reminders = ref<InstanceType<typeof RemindersPanel> | null>(null)

async function load() {
  if (isLoading.value) return
  isLoading.value = true
  loadError.value = ''
  try {
    data.value = await appDashboardApi.get()
  } catch (err) {
    loadError.value = err instanceof ApiError ? err.message : 'Failed to load the dashboard.'
  } finally {
    isLoading.value = false
  }
}

function refresh() {
  void load()
  void reminders.value?.reload()
}

onMounted(load)

const description = computed(() =>
  data.value ? `Today, ${formatDateOnly(data.value.date)}: your balances, today's entries and latest actions.` : undefined,
)
</script>

<template>
  <div>
    <PageHeader title="Dashboard" :description="description">
      <template #actions>
        <BaseButton variant="secondary" :icon="RefreshCw" :loading="isLoading" @click="refresh">Refresh</BaseButton>
      </template>
    </PageHeader>

    <p
      v-if="loadError"
      role="alert"
      class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-600"
    >
      {{ loadError }}
    </p>

    <div
      v-if="!data && isLoading"
      class="mb-3 rounded-lg border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-500"
    >
      Loading the dashboard…
    </div>

    <LoadingOverlay :loading="isLoading && !!data">
      <div v-if="data" class="mb-3 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <DashboardTile
          label="Gold balance"
          :icon="Coins"
          tone="gold"
          :value="formatGrams(data.balance.totals.purity)"
          :caption="`Purity · Grams ${formatGrams(data.balance.totals.grams)}`"
          :to="{ name: 'stock' }"
          link-label="Stocks"
          test-id="tile-gold"
        />
        <DashboardTile
          label="Cash balance"
          :icon="Wallet"
          :value="formatCash(data.balance.cash)"
          :caption="`RTGS ${formatCash(data.balance.rtgs)}`"
          :to="{ name: 'stock' }"
          link-label="Stocks"
          test-id="tile-cash"
        />
        <TodayTiles :today="data.today" :to="{ name: 'one-day-action' }" />
      </div>

      <div v-if="data" class="mb-3 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
        <DailyTrendCharts :trend="data.trend" />
        <ItemBalanceCard :items="data.balance.items" :totals="data.balance.totals" />
      </div>

      <div class="grid grid-cols-1 gap-3 lg:grid-cols-3">
        <div class="min-w-0 lg:col-span-2">
          <ActivityFeed
            v-if="data"
            :activity="data.activity"
            :view-all-to="data.is_head ? { name: 'system-logs' } : undefined"
          />
        </div>
        <div class="min-w-0">
          <RemindersPanel ref="reminders" :today="data?.date" />
        </div>
      </div>
    </LoadingOverlay>
  </div>
</template>
