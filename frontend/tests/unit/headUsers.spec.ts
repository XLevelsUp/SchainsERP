import { describe, expect, it, vi } from 'vitest'
import { nextTick, ref } from 'vue'
import { keepIfOffered, onlyHeads, signedInHead, withoutUser } from '@/lib/headUsers'
import { useHeadAssignedUsers } from '@/lib/useHeadAssignedUsers'
import type { UserDetailListItem } from '@/types'

// Once a head is chosen, a user dropdown offers only its assigned users (2026-12-11).
const user = (id: number, type: string): UserDetailListItem => ({
  id, name: `u${id}`, full_name: `User ${id}`, type, category_name: 'BOTH',
  phone_number: '', profile_img: null, is_active: true,
})
const head = user(1, 'HEAD')
const otherHead = user(2, 'HEAD')
const mine = user(3, 'CUSTOMER')
const theirs = user(4, 'CUSTOMER')
const everyone = [head, otherHead, mine, theirs]

const flush = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('head user helpers', () => {
  it('offers only HEAD users as heads, by role name', () => {
    expect(onlyHeads([...everyone, user(5, 'head')]).map((u) => u.id)).toEqual([1, 2, 5])
  })

  it('opens a cash screen on the signed-in head, and on no head for anyone else (2026-12-17)', () => {
    const heads = onlyHeads(everyone)
    expect(signedInHead(heads, 1, true)).toBe(1)
    expect(signedInHead(heads, 2, true)).toBe(2)
    // A head the dropdown doesn't offer (switched off, not in the list) isn't forced in.
    expect(signedInHead(heads, 9, true)).toBeNull()
    // Not a head: no default, even when the id is in the list.
    expect(signedInHead(heads, 1, false)).toBeNull()
    expect(signedInHead(heads, null, true)).toBeNull()
    expect(signedInHead(heads, undefined, true)).toBeNull()
  })

  it('drops the chosen head and clears a pick no longer offered', () => {
    expect(withoutUser([head, mine], 1).map((u) => u.id)).toEqual([3])
    expect(withoutUser([head, mine], null)).toHaveLength(2)
    expect(keepIfOffered(3, [mine])).toBe(3)
    expect(keepIfOffered(4, [mine])).toBeNull()
    expect(keepIfOffered(null, [mine])).toBeNull()
  })
})

describe('useHeadAssignedUsers', () => {
  it('lists everyone until a head is chosen, then only its assigned users', async () => {
    const allUsers = ref<UserDetailListItem[]>([])
    const headId = ref<number | null>(null)
    const loadAssigned = vi.fn(async (id: number) => (id === 1 ? [head, mine] : [otherHead, theirs]))
    const { heads, choices } = useHeadAssignedUsers({ allUsers, headId: () => headId.value, loadAssigned, includeHead: false })

    allUsers.value = everyone
    await nextTick()
    expect(choices.value).toHaveLength(4)
    expect(heads.value.map((u) => u.id)).toEqual([1, 2])

    headId.value = 1
    await flush()
    expect(loadAssigned).toHaveBeenCalledWith(1)
    expect(choices.value.map((u) => u.id)).toEqual([3])

    headId.value = null
    await flush()
    expect(choices.value).toHaveLength(4)
  })

  it('keeps the head itself when asked, and ignores a late answer', async () => {
    const allUsers = ref(everyone)
    const headId = ref<number | null>(null)
    let releaseFirst: (rows: UserDetailListItem[]) => void = () => {}
    const loadAssigned = vi.fn((id: number) =>
      id === 1
        ? new Promise<UserDetailListItem[]>((resolve) => (releaseFirst = resolve))
        : Promise.resolve([otherHead, theirs]),
    )
    const { choices } = useHeadAssignedUsers({ allUsers, headId: () => headId.value, loadAssigned, includeHead: true })

    headId.value = 1
    await nextTick()
    headId.value = 2
    await flush()
    releaseFirst([head, mine])
    await flush()
    expect(choices.value.map((u) => u.id)).toEqual([2, 4])
  })
})
