import { defineStore } from 'pinia'
import { masterSession } from '@/lib/authSession'
import { useSessionState } from '@/stores/sessionState'
import type { MasterUser } from '@/types'
import { masterAuthApi } from '../lib/masterApi'

// The master console's session: its own accounts, token and storage key.
export const useMasterAuthStore = defineStore('masterAuth', () =>
  useSessionState(masterSession, masterAuthApi, (master: MasterUser) => master),
)
