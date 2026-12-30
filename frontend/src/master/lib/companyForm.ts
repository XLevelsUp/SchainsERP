import type { Company } from '@/types'

/*
| The master console's two forms (2026-12-30) and the checks they make before
| sending. The server checks everything again (Master\CompanyController).
*/

export const PASSWORD_MIN = 8
export const SPECIAL_PASSWORD_MIN = 6

export interface CompanyForm {
  name: string
  code: string
  phone_no: string
  address: string
  logo: File | null
  remove_logo: boolean
}

interface AdminFields {
  admin_name: string
  admin_user_name: string
  admin_password: string
  admin_password_confirmation: string
  admin_special_password: string
  admin_special_password_confirmation: string
}

export interface NewCompanyForm extends CompanyForm, AdminFields {
  // Whose setup lists the new company starts with a copy of.
  copy_from: number | null
}

export interface AdminForm extends AdminFields {
  admin_is_active: boolean
  // The master's own login password.
  current_password: string
}

export type FormErrors = Record<string, string>

const emptyAdmin = (): AdminFields => ({
  admin_name: '',
  admin_user_name: '',
  admin_password: '',
  admin_password_confirmation: '',
  admin_special_password: '',
  admin_special_password_confirmation: '',
})

export function companyForm(company?: Company): CompanyForm {
  return {
    name: company?.name ?? '',
    code: company?.code ?? '',
    phone_no: company?.phone_no ?? '',
    address: company?.address ?? '',
    logo: null,
    remove_logo: false,
  }
}

export function newCompanyForm(companies: Company[]): NewCompanyForm {
  return { ...companyForm(), ...emptyAdmin(), copy_from: companies[0]?.id ?? null }
}

export function adminForm(company: Company): AdminForm {
  return {
    ...emptyAdmin(),
    admin_name: company.admin?.name ?? '',
    admin_user_name: company.admin?.user_name ?? '',
    admin_is_active: company.admin?.is_active ?? true,
    current_password: '',
  }
}

export function companyErrors(form: CompanyForm): FormErrors {
  const errors: FormErrors = {}
  if (!form.name.trim()) errors.name = 'Company name is required.'
  if (!form.code.trim()) errors.code = 'Code is required.'
  else if (!/^[A-Za-z0-9_-]+$/.test(form.code.trim())) errors.code = 'The code may only have letters, digits, - and _.'
  if (form.phone_no.trim() && !/^[0-9]{10}$/.test(form.phone_no.trim())) {
    errors.phone_no = 'Phone number must be exactly 10 digits.'
  }
  return errors
}

/** `keepEmpty`: an existing admin keeps a password left empty. */
export function adminErrors(form: AdminFields, keepEmpty: boolean): FormErrors {
  const errors: FormErrors = {}
  if (!form.admin_name.trim()) errors.admin_name = "The admin's name is required."
  if (!form.admin_user_name.trim()) errors.admin_user_name = 'User name is required.'

  const check = (field: 'admin_password' | 'admin_special_password', min: number) => {
    const value = form[field]
    if (!value && keepEmpty) return
    if (value.length < min) errors[field] = `At least ${min} characters.`
    else if (form[`${field}_confirmation`] !== value) errors[`${field}_confirmation`] = "The two passwords don't match."
  }
  check('admin_password', PASSWORD_MIN)
  check('admin_special_password', SPECIAL_PASSWORD_MIN)
  if (!errors.admin_special_password && form.admin_special_password && form.admin_special_password === form.admin_password) {
    errors.admin_special_password = 'The special password must be different from the login password.'
  }
  return errors
}
