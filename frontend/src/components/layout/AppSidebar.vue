<script setup lang="ts">
import { ref } from 'vue'
import { ChevronsLeft, ChevronsRight, LogOut, Menu, ShieldCheck, X } from 'lucide-vue-next'
import { RouterLink, useRoute } from 'vue-router'
import type { NavItem, NavLink } from '@/types/nav'
import NavGroupItem from './NavGroupItem.vue'
import { NAV_ITEM_ACTIVE, NAV_ITEM_IDLE } from './navClasses'

/*
| Presentational: the shells own the session. AppShell passes the app's
| navigation and store, AdminShell the admin console's, so both realms share
| one sidebar and look like one product. `variant: 'admin'` swaps the mark
| for a shield and shows the badge, so it's always clear which side you're on.
|
| Charcoal navigation rail (brand guide, 2026-12-10): graphite surface,
| light labels, and a champagne marker on the active item. The classes are
| shared with NavGroupItem through navClasses.ts.
*/
const props = withDefaults(
  defineProps<{
    items: NavItem[]
    title: string
    variant?: 'app' | 'admin'
    // Short label beside the title, e.g. "Admin".
    badge?: string
    userName?: string | null
    isSigningOut?: boolean
    // A link above Sign out, e.g. into the admin console or back to the app.
    footerLink?: NavLink | null
    // The legacy frame (2026-12-24, app only): a 230px menu with a 50px logo
    // area, as the legacy screens, so page contents start where theirs do.
    // The shell's top bar then carries the collapse toggle (toggleCollapsed).
    legacyFrame?: boolean
  }>(),
  { variant: 'app', badge: undefined, userName: null, isSigningOut: false, footerLink: null, legacyFrame: false },
)

const emit = defineEmits<{ (e: 'sign-out'): void }>()

const route = useRoute()

const isCollapsed = ref(false)
const isMobileOpen = ref(false)

function toggleCollapsed() {
  isCollapsed.value = !isCollapsed.value
}

function expandSidebar() {
  isCollapsed.value = false
}

defineExpose({ toggleCollapsed, isCollapsed })

// Width on large screens: the legacy 230px (50px collapsed), else ours.
const asideWidth = () =>
  props.legacyFrame ? (isCollapsed.value ? 'lg:w-[50px]' : 'lg:w-[230px]') : isCollapsed.value ? 'lg:w-[68px]' : 'lg:w-64'

// App: a champagne tile with the graphite "S". Console: the shield in
// champagne on a lighter tile, next to the Admin badge.
const markClass = props.variant === 'admin' ? 'bg-white/10 text-gold-500' : 'bg-gold-500 text-slate-900'
</script>

<template>
  <header
    class="flex h-14 shrink-0 items-center justify-between border-b border-white/10 bg-slate-900 px-4 lg:hidden print:hidden"
  >
    <div class="flex items-center gap-2">
      <div class="flex h-8 w-8 items-center justify-center rounded-md text-sm font-bold" :class="markClass">
        <ShieldCheck v-if="variant === 'admin'" class="h-4 w-4" aria-hidden="true" />
        <template v-else>S</template>
      </div>
      <span class="text-sm font-semibold text-white">{{ title }}</span>
      <span
        v-if="badge"
        class="rounded bg-gold-500 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-slate-900 uppercase"
        >{{ badge }}</span
      >
    </div>
    <button
      type="button"
      class="rounded-md p-2 text-slate-300 hover:bg-white/10 hover:text-white"
      aria-label="Toggle menu"
      @click="isMobileOpen = !isMobileOpen"
    >
      <component :is="isMobileOpen ? X : Menu" class="h-5 w-5" />
    </button>
  </header>

  <div
    v-if="isMobileOpen"
    class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden"
    @click="isMobileOpen = false"
  />

  <aside
    class="fixed inset-y-0 left-0 z-40 flex h-dvh w-64 shrink-0 -translate-x-full flex-col bg-slate-900 transition-transform duration-200 print:hidden lg:static lg:translate-x-0"
    :class="[isMobileOpen ? 'translate-x-0' : '', asideWidth()]"
  >
    <div
      class="flex shrink-0 items-center gap-2 border-b border-white/10"
      :class="legacyFrame ? 'h-16 px-4 lg:h-[50px] lg:px-3' : 'h-16 px-4'"
    >
      <div
        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-sm font-bold"
        :class="markClass"
      >
        <ShieldCheck v-if="variant === 'admin'" class="h-4 w-4" aria-hidden="true" />
        <template v-else>S</template>
      </div>
      <span v-if="!isCollapsed" class="truncate text-sm font-semibold text-white">{{ title }}</span>
      <span
        v-if="badge && !isCollapsed"
        class="rounded bg-gold-500 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-slate-900 uppercase"
        >{{ badge }}</span
      >
    </div>

    <nav class="flex-1 space-y-1 overflow-y-auto" :class="legacyFrame ? 'p-3 lg:p-2' : 'p-3'">
      <!-- Not keyed by label: the company group's label changes once its name
           has loaded, which would close a group already opened. -->
      <template v-for="item in items" :key="item.type === 'group' ? `group:${item.children[0]?.to ?? item.label}` : item.to">
        <NavGroupItem
          v-if="item.type === 'group'"
          :group="item"
          :collapsed="isCollapsed"
          @expand-sidebar="expandSidebar"
        />
        <RouterLink
          v-else
          :to="item.to"
          class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors"
          :class="[route.path === item.to ? NAV_ITEM_ACTIVE : NAV_ITEM_IDLE, isCollapsed ? 'justify-center' : '']"
          :title="isCollapsed ? item.label : undefined"
          @click="isMobileOpen = false"
        >
          <component :is="item.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
          <span v-if="!isCollapsed">{{ item.label }}</span>
        </RouterLink>
      </template>
    </nav>

    <div class="shrink-0 border-t border-white/10 p-3">
      <div v-if="userName && !isCollapsed" class="truncate px-3 pb-2 text-sm text-slate-400">
        {{ userName }}
      </div>
      <RouterLink
        v-if="footerLink"
        :to="footerLink.to"
        class="flex w-full items-center gap-3 rounded-md px-3 py-2 text-sm font-medium"
        :class="[NAV_ITEM_IDLE, isCollapsed ? 'justify-center' : '']"
        :title="isCollapsed ? footerLink.label : undefined"
        @click="isMobileOpen = false"
      >
        <component :is="footerLink.icon" class="h-4 w-4 shrink-0" aria-hidden="true" />
        <span v-if="!isCollapsed">{{ footerLink.label }}</span>
      </RouterLink>
      <button
        type="button"
        class="flex w-full items-center gap-3 rounded-md px-3 py-2 text-sm font-medium disabled:cursor-not-allowed disabled:opacity-60"
        :class="[NAV_ITEM_IDLE, isCollapsed ? 'justify-center' : '']"
        :title="isCollapsed ? 'Sign out' : undefined"
        :disabled="isSigningOut"
        @click="emit('sign-out')"
      >
        <LogOut class="h-4 w-4 shrink-0" />
        <span v-if="!isCollapsed">{{ isSigningOut ? 'Signing out…' : 'Sign out' }}</span>
      </button>
      <button
        v-if="!legacyFrame"
        type="button"
        class="mt-1 hidden w-full items-center justify-center gap-2 rounded-md px-3 py-2 text-sm font-medium text-slate-400 hover:bg-white/5 hover:text-white lg:flex"
        :aria-label="isCollapsed ? 'Expand sidebar' : 'Collapse sidebar'"
        @click="toggleCollapsed"
      >
        <component :is="isCollapsed ? ChevronsRight : ChevronsLeft" class="h-4 w-4 shrink-0" />
        <span v-if="!isCollapsed">Collapse</span>
      </button>
    </div>
  </aside>
</template>
