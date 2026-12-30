import 'vue-router'
import type { AppPermission } from './auth'

declare module 'vue-router' {
  interface RouteMeta {
    // App pages only: the signed-in user needs this permission
    // (lib/appPermissions.ts), or they're sent to the dashboard.
    permission?: AppPermission
    // App pages only: HEAD users alone, others go to the dashboard
    // (Roles History lists everyone's balances, 2026-12-01).
    headOnly?: boolean
    // Which session a route belongs to: the operational app (default) or the
    // admin console. Each has its own sign-in, token and layout. Set on the
    // parent record; children inherit it through the merged meta.
    realm?: 'app' | 'admin' | 'master'
    requiresAuth?: boolean
    // Sign-in screens: someone already signed in to this realm is sent on
    // to its home page instead.
    guestOnly?: boolean
    // A page copied to the legacy layout (2026-12-24, Stocks first): the app
    // shell drops its own padding, and the page sets the legacy spacing itself.
    legacyLayout?: boolean
  }
}
