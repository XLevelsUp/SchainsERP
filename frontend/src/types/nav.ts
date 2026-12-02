import type { Component } from 'vue'
import type { AppPermission } from './auth'

export interface NavLink {
  type: 'link'
  label: string
  to: string
  icon: Component
  // Shown only to a user with this permission (lib/appPermissions.ts).
  permission?: AppPermission
  // App only: shown to HEAD users alone (pages listing everyone's
  // balances, BalanceVisibility). Roles History, 2026-12-01.
  headOnly?: boolean
}

export interface NavGroup {
  type: 'group'
  label: string
  icon: Component
  children: NavLink[]
}

export type NavItem = NavLink | NavGroup
