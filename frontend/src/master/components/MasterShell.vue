<script setup lang="ts">
import { Building2, KeyRound } from 'lucide-vue-next'
import { useRouter } from 'vue-router'
import AppSidebar from '@/components/layout/AppSidebar.vue'
import { APP_NAME } from '@/lib/constants'
import type { NavItem } from '@/types/nav'
import { useMasterAuthStore } from '../stores/masterAuth'

const router = useRouter()
const masterAuth = useMasterAuthStore()

const items: NavItem[] = [
  { type: 'link', label: 'Companies', to: '/master', icon: Building2 },
  { type: 'link', label: 'My account', to: '/master/account', icon: KeyRound },
]

async function handleSignOut() {
  await masterAuth.logout()
  router.push({ name: 'master-login' })
}
</script>

<template>
  <!-- The admin console's frame (AdminShell). -->
  <div class="relative flex h-dvh flex-col overflow-hidden bg-slate-50 lg:flex-row">
    <AppSidebar
      variant="admin"
      badge="Master"
      :items="items"
      :title="APP_NAME"
      :user-name="masterAuth.user?.name"
      :is-signing-out="masterAuth.isLoggingOut"
      @sign-out="handleSignOut"
    />
    <main class="relative min-w-0 flex-1 overflow-y-auto p-3 sm:p-6">
      <RouterView />
    </main>
  </div>
</template>
