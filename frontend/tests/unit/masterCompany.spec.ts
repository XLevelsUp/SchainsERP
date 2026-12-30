import { describe, expect, it } from 'vitest'
import { adminErrors, adminForm, companyErrors, companyForm, newCompanyForm } from '@/master/lib/companyForm'
import { REALMS } from '@/router/realms'
import type { Company } from '@/types'

const nihaa: Company = {
  id: 1, name: 'NIHAA JEWELS', code: 'NIHAA', logo_url: null, phone_no: null, address: null, is_active: true, created_at: null,
  admin: { id: 1, name: 'Office', user_name: 'admin', is_active: false, last_login_at: null },
}
const good = { ...newCompanyForm([nihaa]), name: 'SAKTHI CHAINS', code: 'sakthi', admin_name: 'A', admin_user_name: 'a', admin_password: 'password1', admin_password_confirmation: 'password1', admin_special_password: 'special', admin_special_password_confirmation: 'special' }

describe('master console: company form', () => {
  it('starts a new company from the first company, and an edit from its own values', () => {
    expect(newCompanyForm([nihaa]).copy_from).toBe(1)
    expect(newCompanyForm([]).copy_from).toBeNull()
    expect(companyForm(nihaa)).toMatchObject({ name: 'NIHAA JEWELS', phone_no: '', remove_logo: false })
  })

  it('checks the name, code and phone', () => {
    expect(companyErrors(good)).toEqual({})
    expect(Object.keys(companyErrors({ ...good, name: ' ', code: 'a b', phone_no: '123' }))).toEqual(['name', 'code', 'phone_no'])
  })

  it('needs both passwords for a new admin, twice and different', () => {
    expect(adminErrors(good, false)).toEqual({})
    expect(adminErrors({ ...good, admin_password: 'short' }, false).admin_password).toMatch('8')
    expect(adminErrors({ ...good, admin_password_confirmation: 'x' }, false)).toHaveProperty('admin_password_confirmation')
    expect(adminErrors({ ...good, admin_special_password: 'password1', admin_special_password_confirmation: 'password1' }, false)).toHaveProperty('admin_special_password')
  })

  it("keeps an existing admin's password when left empty", () => {
    const form = adminForm(nihaa)
    expect(form.admin_is_active).toBe(false)
    expect(adminErrors(form, true)).toEqual({})
    expect(Object.keys(adminErrors(form, false))).toEqual(['admin_password', 'admin_special_password'])
  })

  it('has its own sign-in area', () => {
    expect(REALMS.master).toEqual({ loginRoute: 'master-login', homeRoute: 'master-companies', homePath: '/master' })
  })
})
