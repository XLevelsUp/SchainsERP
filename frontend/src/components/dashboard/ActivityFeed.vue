<script setup lang="ts">
import { RouterLink, type RouteLocationRaw } from 'vue-router'
import { History } from 'lucide-vue-next'
import BaseCard from '@/components/ui/BaseCard.vue'
import { formatDateTime } from '@/lib/date'
import { systemLogActionLabel, systemLogModuleClass, systemLogModuleLabel } from '@/lib/systemLogLabels'
import type { DashboardActivity } from '@/types'

/*
| Recent activity (2026-12-16): the latest system log entries, newest first,
| labelled as on the System Logs page. A feed, not a listing table, so no
| Columns button. `viewAllTo` links to System Logs (heads only in the app).
*/
defineProps<{ activity: DashboardActivity; viewAllTo?: RouteLocationRaw }>()
</script>

<template>
  <BaseCard data-testid="dashboard-activity">
    <div class="mb-2 flex items-center justify-between gap-2">
      <div class="flex items-center gap-2">
        <History class="h-4 w-4 text-slate-400" aria-hidden="true" />
        <h2 class="text-sm font-semibold text-slate-900">Recent activity</h2>
        <span class="text-xs text-slate-500">{{ activity.scope === 'all' ? 'Everyone' : 'Your actions' }}</span>
      </div>
      <RouterLink
        v-if="viewAllTo"
        :to="viewAllTo"
        class="text-xs font-medium text-brand-700 hover:text-brand-600 hover:underline"
      >
        View all
      </RouterLink>
    </div>

    <p v-if="activity.rows.length === 0" class="py-6 text-center text-sm text-slate-500">No activity yet.</p>

    <ol v-else class="max-h-[26rem] divide-y divide-slate-100 overflow-y-auto">
      <li v-for="row in activity.rows" :key="row.id" class="flex flex-col gap-0.5 py-1.5 pr-1">
        <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
          <span
            v-if="row.module"
            class="inline-flex rounded px-1.5 py-0.5 text-[11px] leading-4 font-medium"
            :class="systemLogModuleClass(row.module)"
          >
            {{ systemLogModuleLabel(row.module) }}
          </span>
          <span class="text-[13px] font-medium text-slate-900">
            {{ row.action ? systemLogActionLabel(row.action) : 'Action' }}
          </span>
          <time class="ml-auto text-xs whitespace-nowrap text-slate-500 tabular-nums" :datetime="row.created_at ?? undefined">
            {{ formatDateTime(row.created_at) }}
          </time>
        </div>
        <p v-if="row.description" class="truncate text-xs text-slate-600" :title="row.description">
          {{ row.description }}
        </p>
        <p class="text-xs text-slate-500">
          by <span class="font-medium text-slate-700">{{ row.actor }}</span>
          <span v-if="row.actor_type === 'admin'" class="ml-1 rounded bg-slate-100 px-1 text-[10px] text-slate-600 uppercase">
            Admin
          </span>
        </p>
      </li>
    </ol>
  </BaseCard>
</template>
