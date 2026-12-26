import { describe, expect, it } from 'vitest'
import { exactPhoneMatch, phoneSearchMatches } from '@/lib/phoneUserSearch'

const users = [
  { id: 1, name: 'Ravi', phone_number: '9876543210' },
  { id: 2, name: 'Kumar', phone_number: '9876500000' },
  { id: 3, name: 'Anitha', phone_number: '9123456789' },
]
const label = (u: (typeof users)[number]) => `${u.name}(CUSTOMER, ${u.phone_number})`

describe('Stocks Phone Number Search', () => {
  it('lists the users whose phone holds the typed digits', () => {
    expect(phoneSearchMatches(users, '98765', label).map((u) => u.id)).toEqual([1, 2])
    expect(phoneSearchMatches(users, '00', label).map((u) => u.id)).toEqual([2])
    expect(phoneSearchMatches(users, '98765 43', label).map((u) => u.id)).toEqual([1])
  })

  it('matches the label when the text is not a number, and nothing when empty', () => {
    expect(phoneSearchMatches(users, 'kum', label).map((u) => u.id)).toEqual([2])
    expect(phoneSearchMatches(users, '  ', label)).toEqual([])
  })

  it('picks the one user a full 10-digit number belongs to', () => {
    expect(exactPhoneMatch(users, '9123456789')?.id).toBe(3)
    expect(exactPhoneMatch(users, '912345678')).toBeNull()
    expect(exactPhoneMatch([...users, { id: 4, name: 'Twin', phone_number: '9123456789' }], '9123456789')).toBeNull()
  })
})
