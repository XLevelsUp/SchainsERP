// A company using the system (2026-12-30), as its own accounts see it.
export interface CompanySummary {
  id: number
  name: string
  code: string
  logo_url: string | null
}

// The one admin of a company, as the master console sees it.
export interface CompanyAdmin {
  id: number
  name: string
  user_name: string
  is_active: boolean
  last_login_at: string | null
}

// A row of the master console's Companies page (Master\CompanyController).
export interface Company extends CompanySummary {
  phone_no: string | null
  address: string | null
  is_active: boolean
  created_at: string | null
  admin: CompanyAdmin | null
}

// A master console account: the team that runs the system. No company.
export interface MasterUser {
  id: number
  name: string
  user_name: string
  is_active: boolean
  last_login_at: string | null
  password_changed_at: string | null
}
