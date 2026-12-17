import type { UserDetailListItem } from '@/types'

/*
| Head and user dropdowns side by side (2026-12-11): once a head is chosen,
| the user dropdown offers only that head's assigned users.
|   - Cash screens: the users whose Head lists include it (module=cash; no
|     separate Cash heads since 2026-12-17), without the head itself (it
|     can't deal with itself).
|   - Console report filters: the users in its Head lists (module=stock), with
|     the head itself (a head enters, gives and receives entries).
| The lists come from GET /user-details?head_id= (userDetailsApi.list's
| headId option); these helpers only shape them.
*/

/** HEAD-role users only: what a Head dropdown offers. */
export function onlyHeads(users: UserDetailListItem[]): UserDetailListItem[] {
  return users.filter((user) => (user.type ?? '').toUpperCase() === 'HEAD')
}

/** The list without one user (the chosen head on cash screens). */
export function withoutUser(users: UserDetailListItem[], userId: number | null): UserDetailListItem[] {
  return userId === null ? users : users.filter((user) => user.id !== userId)
}

/**
 * The head a cash screen opens on (2026-12-17): a signed-in head is its own
 * Head, when the Head dropdown offers it. Anyone else starts with none.
 */
export function signedInHead(
  heads: UserDetailListItem[],
  myId: number | null | undefined,
  isHead: boolean,
): number | null {
  return isHead && myId != null && heads.some((head) => head.id === myId) ? myId : null
}

/** Keeps a picked id only while it's still offered; otherwise clears it. */
export function keepIfOffered(id: number | null, users: UserDetailListItem[]): number | null {
  return id !== null && users.some((user) => user.id === id) ? id : null
}
