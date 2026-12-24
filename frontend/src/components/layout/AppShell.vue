<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Menu } from 'lucide-vue-next'
import { useAuthStore } from '@/stores/auth'
import { buildNavItems, visibleNavItems } from '@/lib/nav'
import { api } from '@/lib/api'
import { useCompanyName } from '@/lib/companyName'
import { APP_NAME } from '@/lib/constants'
import AppSidebar from './AppSidebar.vue'

const router = useRouter()
const route = useRoute()
const auth = useAuthStore()
const sidebar = ref<InstanceType<typeof AppSidebar> | null>(null)
// A page copied to the legacy layout sets its own spacing (route meta).
const legacyPage = computed(() => route.meta.legacyLayout === true)
const initial = computed(() => (auth.user?.name ?? '?').trim().charAt(0).toUpperCase())
// Heads the company group in the menu (the `company_name` setting).
const companyName = useCompanyName(api)

// Only what the signed-in user's permissions (lib/appPermissions.ts) and
// role (head-only links) allow.
const visibleNav = computed(() => visibleNavItems(buildNavItems(companyName.value), auth.can, auth.isHead))

// auth.logout() revokes the token server-side before clearing the local
// session, and never rejects — so the redirect below always runs.
async function handleSignOut() {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <!--
    relative on the frame and on <main> (2026-12-15): an absolutely placed
    element with no positioned ancestor (a screen-reader label in a table
    header, say) otherwise escaped the frame and made the whole window
    scroll, sliding the app up over a white band. h-dvh (was h-screen): the visible height
    on phones, whose browser bars change 100vh.
  -->
  <!--
    The legacy frame (2026-12-24, agreed): a 230px menu and, on large
    screens, a 50px top bar with the menu toggle (☰) and the signed-in
    user, so every page's content starts at the legacy spot (230, 50).
  -->
  <div class="relative flex h-dvh flex-col overflow-hidden bg-slate-50 lg:flex-row">
    <AppSidebar
      ref="sidebar"
      :items="visibleNav"
      :title="APP_NAME"
      :user-name="auth.user?.name"
      :is-signing-out="auth.isLoggingOut"
      legacy-frame
      @sign-out="handleSignOut"
    />
    <div class="relative flex min-h-0 min-w-0 flex-1 flex-col">
      <header
        class="hidden h-[50px] shrink-0 items-center justify-between border-b border-slate-200 bg-white pr-[15px] pl-[15px] lg:flex print:hidden"
      >
        <button
          type="button"
          class="flex h-[30px] w-[30px] items-center justify-center rounded text-slate-600 hover:bg-slate-100 hover:text-ink-900"
          :aria-label="sidebar?.isCollapsed ? 'Expand menu' : 'Collapse menu'"
          @click="sidebar?.toggleCollapsed()"
        >
          <Menu class="h-[18px] w-[18px]" />
        </button>
        <div class="flex items-center gap-2 text-sm text-slate-700">
          <span
            class="flex h-[25px] w-[25px] items-center justify-center rounded-full bg-slate-900 text-xs font-semibold text-white"
            aria-hidden="true"
            >{{ initial }}</span
          >
          {{ auth.user?.name }}
        </div>
      </header>
      <main class="relative min-h-0 min-w-0 flex-1 overflow-y-auto" :class="legacyPage ? '' : 'p-3 sm:p-6'">
        <RouterView />
      </main>
    </div>
  </div>
</template>
