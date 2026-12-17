// Salary (2026-12-10): the admin console's Salary Components, Salary Details
// and Salary Given Details (GET|POST /admin/salary/*). Money is whole rupees
// on per-day salaries; totals and amounts come as 2-decimal strings.

export interface SalaryComponent {
  component_id: number
  component_name: string
  // 0–100, 2 decimals, e.g. "40.00". Stored and shown only.
  percentage: string
  is_active: boolean
  created_at: string | null
  updated_at: string | null
}

export interface SalaryComponentFormValues {
  component_name: string
  percentage: string
  is_active: boolean
}

/** A salary person, for the forms and the Employee filters. */
export interface SalaryPerson {
  user_id: number
  name: string
  user_name: string
  is_active: boolean
  per_day_salary: number
  monthly_basic_salary: number | null
  // Salary Details only (2026-12-17): the person's heads (Head lists), in
  // mapping order. The form's Head starts on the first one.
  head_ids?: number[]
}

/** An active head, for Salary Details' Head field (2026-12-17). */
export interface SalaryHead {
  user_id: number
  name: string
}

export interface SalaryDetail {
  salary_id: number
  employee_id: number
  employee_name: string | null
  salary_component_id: number
  salary_type: string | null
  // The head that stands for the company in the period's cash entry, and
  // that entry (type SALARY, 2026-12-17). Null on periods saved before.
  head_id: number | null
  head_name: string | null
  cash_txn_id: number | null
  from_date: string
  to_date: string
  working_days: number
  leave_days: number
  per_day_salary: number
  total_salary: string
  added_by_name: string | null
  created_at: string | null
}

export interface SalaryDetailsResult {
  details: SalaryDetail[]
  employees: SalaryPerson[]
  components: SalaryComponent[]
  heads: SalaryHead[]
}

/** What the form sends; days and total are worked out by the server. */
export interface SalaryDetailFormValues {
  employee_id: number
  head_id: number
  salary_component_id: number
  from_date: string
  to_date: string
  leave_days: number
  per_day_salary: number | null
}

export type SalaryGivenSource = 'CASH' | 'MANUAL'

export interface SalaryGiven {
  given_id: number
  employee_id: number
  employee_name: string | null
  given_date: string
  amount: string
  remarks: string | null
  source: SalaryGivenSource
  // The Cash Out that wrote it (source CASH).
  cash_txn_id: number | null
  added_by_name: string | null
  created_at: string | null
}

export interface SalaryGivenResult {
  given: SalaryGiven[]
  employees: SalaryPerson[]
}

/**
 * GET /cash-txn-details/salary-summary?user_id= (app, 2026-12-17): Cash
 * Management's green box. The person's latest saved salary period (every
 * salary type for those same dates added together) and their cash balance,
 * negative while the company owes them. cash_balance is null for a viewer
 * who may not see it.
 */
export interface CashSalarySummary {
  user_id: number
  name: string
  is_salary_person: boolean
  cash_balance: string | null
  period: {
    from_date: string
    to_date: string
    total_salary: string
    salary_types: string[]
  } | null
}

export interface SalaryGivenFormValues {
  employee_id: number
  given_date: string
  amount: string
  remarks: string
}
