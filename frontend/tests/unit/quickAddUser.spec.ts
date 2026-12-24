import { describe, expect, it } from 'vitest'
import { quickAddErrors, quickAddRoles, withMe } from '@/lib/quickAddUser'
import type { Role } from '@/types'

const role = (id: number, name: string, isActive = true) => ({ id, role: name, is_active: isActive }) as Role

describe('Add User on the Stocks page', () => {
  it('offers every active role but ADMIN and HEAD', () => {
    const roles = [role(1, 'CUSTOMER'), role(3, 'HEAD'), role(7, 'ADMIN'), role(5, 'SALARY'), role(8, 'CHIT', false), role(9, ' head ')]
    expect(quickAddRoles(roles).map((r) => r.role)).toEqual(['CUSTOMER', 'SALARY'])
  })

  it('keeps the signed-in user among the heads', () => {
    expect(withMe([], 4)).toEqual([4])
    expect(withMe([2], 4)).toEqual([4, 2])
    expect(withMe([2, 4], 4)).toEqual([2, 4])
    expect(withMe([2], null)).toEqual([2])
  })

  it('needs all four fields', () => {
    expect(Object.keys(quickAddErrors({ role_id: null, name: ' ', phone_no: '123', head_ids: [] })).sort()).toEqual(
      ['head_ids', 'name', 'phone_no', 'role_id'],
    )
    expect(quickAddErrors({ role_id: 1, name: 'Ravi', phone_no: '9600000001', head_ids: [4] })).toEqual({})
    expect(quickAddErrors({ role_id: 1, name: 'x'.repeat(56), phone_no: '9600000001', head_ids: [4] }).name).toBeTruthy()
  })
})
