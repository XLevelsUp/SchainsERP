import { defineStore } from 'pinia'
import { reactive, ref, type Ref } from 'vue'
import { adminApi } from '@/admin/lib/adminApi'
import { api } from './api'
import { adminSession, appSession } from './authSession'
import type { ColumnPreference } from './columnPrefs'
import { createColumnPrefsApi, type ColumnPrefsApi } from './columnPrefsApi'

/*
| The signed-in account's saved column setups, one cache per realm: loaded
| once when the first table asks, then kept until the account changes (a
| different token). A change shows at once and is saved in the background;
| if loading or saving fails, tables keep working with what's on screen.
*/

export type ColumnPrefsRealm = 'app' | 'admin'

interface AccountCache {
  token: string | null
  tables: Record<string, ColumnPreference>
  // Changed on this screen, so a late load must not overwrite them.
  changed: Set<string>
  loading: Promise<void> | null
  // Saves run one after another, so the last choice is the one kept.
  saving: Promise<void>
  error: Ref<string>
}

export function createColumnPrefsStore(client: ColumnPrefsApi, getToken: () => string | null) {
  let cache: AccountCache | null = null

  function current(): AccountCache {
    const token = getToken()
    if (!cache || cache.token !== token) {
      cache = {
        token,
        tables: reactive({}),
        changed: new Set(),
        loading: null,
        saving: Promise.resolve(),
        error: ref(''),
      }
    }
    return cache
  }

  function load(): Promise<void> {
    const account = current()
    if (!account.token) return Promise.resolve()
    account.loading ??= client.list().then(
      (saved) => {
        for (const [key, preference] of Object.entries(saved ?? {})) {
          if (!account.changed.has(key)) account.tables[key] = preference
        }
      },
      () => {
        // Try again the next time a table opens.
        account.loading = null
      },
    )
    return account.loading
  }

  function write(account: AccountCache, request: () => Promise<unknown>): Promise<void> {
    account.saving = account.saving.then(async () => {
      try {
        await request()
        account.error.value = ''
      } catch {
        account.error.value = "Couldn't save your column choice. It will apply only until you leave."
      }
    })
    return account.saving
  }

  return {
    load,
    get: (tableKey: string): ColumnPreference | undefined => current().tables[tableKey],
    error: (): string => current().error.value,
    save(tableKey: string, preference: ColumnPreference): Promise<void> {
      const account = current()
      account.changed.add(tableKey)
      account.tables[tableKey] = preference
      return write(account, () => client.save(tableKey, preference))
    },
    reset(tableKey: string): Promise<void> {
      const account = current()
      account.changed.add(tableKey)
      delete account.tables[tableKey]
      return write(account, () => client.reset(tableKey))
    },
  }
}

export type ColumnPrefsStore = ReturnType<typeof createColumnPrefsStore>

// One Pinia store per realm, like the two auth stores.
const useAppColumnPrefs = defineStore('columnPrefs', () =>
  createColumnPrefsStore(createColumnPrefsApi(api), appSession.getToken),
)
const useAdminColumnPrefs = defineStore('adminColumnPrefs', () =>
  createColumnPrefsStore(createColumnPrefsApi(adminApi), adminSession.getToken),
)

export function columnPrefsStore(realm: ColumnPrefsRealm) {
  return realm === 'admin' ? useAdminColumnPrefs() : useAppColumnPrefs()
}
