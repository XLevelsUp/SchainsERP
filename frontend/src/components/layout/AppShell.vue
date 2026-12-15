<script setup lang="ts">
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { buildNavItems, visibleNavItems } from '@/lib/nav'
import { api } from '@/lib/api'
import { useCompanyName } from '@/lib/companyName'
import { APP_NAME } from '@/lib/constants'
import AppSidebar from './AppSidebar.vue'

const router = useRouter()
const auth = useAuthStore()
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
  <div class="relative flex h-dvh flex-col overflow-hidden bg-slate-50 lg:flex-row">
    <AppSidebar
      :items="visibleNav"
      :title="APP_NAME"
      :user-name="auth.user?.name"
      :is-signing-out="auth.isLoggingOut"
      @sign-out="handleSignOut"
    />
    <main class="relative min-w-0 flex-1 overflow-y-auto p-3 sm:p-6">
      <RouterView />
    </main>
  </div>
</template>
