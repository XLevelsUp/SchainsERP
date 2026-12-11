import { computed, ref, watch, type Ref } from 'vue'
import type { UserDetailListItem } from '@/types'
import { onlyHeads, withoutUser } from './headUsers'

/*
| A Head dropdown next to user dropdowns (2026-12-11; rules in headUsers.ts).
|
| - `heads`: the HEAD users of `allUsers`, for the Head dropdown.
| - `choices`: what the user dropdowns offer. No head chosen: `allUsers` as
|   before. A head chosen: `loadAssigned(headId)` (GET /user-details?head_id=),
|   without the head itself unless `includeHead`.
| - A late answer for a head no longer chosen is dropped. If loading fails the
|   previous list stays, so the pickers never blank on a hiccup.
|
| Callers clear a picked user that `choices` no longer offers (keepIfOffered).
*/
export function useHeadAssignedUsers(options: {
  allUsers: Ref<UserDetailListItem[]>
  headId: () => number | null
  loadAssigned: (headId: number) => Promise<UserDetailListItem[]>
  includeHead: boolean
}) {
  const heads = computed(() => onlyHeads(options.allUsers.value))
  const choices = ref<UserDetailListItem[]>(options.allUsers.value)
  let request = 0

  async function refresh() {
    const headId = options.headId()
    const mine = ++request
    if (headId === null) {
      choices.value = options.allUsers.value
      return
    }
    try {
      const rows = await options.loadAssigned(headId)
      if (mine !== request) return
      choices.value = options.includeHead ? rows : withoutUser(rows, headId)
    } catch {
      // Keep the previous list.
    }
  }

  watch(options.headId, refresh)
  watch(options.allUsers, () => {
    if (options.headId() === null) choices.value = options.allUsers.value
  })

  return { heads, choices, refresh }
}
