import { arrangeFields } from './columnPrefs'
import { formatDateOnly } from './date'
import type {
  CashSalarySummary,
  DataTableColumn,
  SalaryComponent,
  SalaryDetail,
  SalaryGiven,
  SalaryHead,
  SalaryPerson,
} from '@/types'

/*
|--------------------------------------------------------------------------
| Salary (agreed 2026-12-10): the pay rules, filters, columns and CSVs of
| the console's three salary pages.
|--------------------------------------------------------------------------
| The rules mirror App\Support\SalaryRules so the form can show its figures
| as they're typed; the server always works them out again on save.
|  - Per-day salary = monthly basic / 30.5, rounded half up to whole rupees.
|  - A Sunday is always paid, so leave can only fall on non-Sundays.
|  - Working days = calendar days - leave days; total = working days x per day.
|--------------------------------------------------------------------------
*/

export const MAX_PERIOD_DAYS = 366

/** basic / 30.5 rounded half up: floor((4b + 61) / 122). 0 for no basic. */
export function perDayFromBasic(monthlyBasic: number): number {
  if (!Number.isFinite(monthlyBasic) || monthlyBasic <= 0) return 0
  return Math.floor((4 * Math.floor(monthlyBasic) + 61) / 122)
}

const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/
const DAY_MS = 86_400_000

function utcDay(value: string): number | null {
  if (!DATE_PATTERN.test(value)) return null
  const [y, m, d] = value.split('-').map(Number) as [number, number, number]
  const time = Date.UTC(y, m - 1, d)
  return Number.isNaN(time) ? null : time
}

/** Calendar days from → to, both included; null when either date is missing or To is before From. */
export function calendarDays(from: string, to: string): number | null {
  const start = utcDay(from)
  const end = utcDay(to)
  if (start === null || end === null || end < start) return null
  return Math.round((end - start) / DAY_MS) + 1
}

/** The period's days that can be leave (every day but Sundays). */
export function leaveableDays(from: string, to: string): number | null {
  const days = calendarDays(from, to)
  const start = utcDay(from)
  if (days === null || start === null) return null
  let sundays = Math.floor(days / 7)
  const startWeekday = new Date(start).getUTCDay()
  for (let i = 0; i < days % 7; i++) {
    if ((startWeekday + i) % 7 === 0) sundays++
  }
  return days - sundays
}

export interface SalaryPreview {
  calendarDays: number
  leaveableDays: number
  workingDays: number
  total: number
}

/** The figures a period would save with; null until the dates make sense. */
export function salaryPreview(from: string, to: string, leaveDays: number, perDay: number): SalaryPreview | null {
  const days = calendarDays(from, to)
  const leaveable = leaveableDays(from, to)
  if (days === null || leaveable === null) return null
  const leave = Math.max(0, Math.floor(leaveDays || 0))
  const working = days - Math.min(leave, leaveable)
  return { calendarDays: days, leaveableDays: leaveable, workingDays: working, total: working * Math.max(0, Math.floor(perDay || 0)) }
}

// ---- display -----------------------------------------------------------------

const rupeeFormat = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 2 })

/** Indian grouping, paise only when there are any: 28530 → "28,530", "11803.20" → "11,803.2". */
export function formatRupees(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') return '—'
  const n = Number(value)
  return Number.isFinite(n) ? rupeeFormat.format(n) : String(value)
}

// ---- Salary Details -> Cash Management (2026-12-17) ------------------------------------

/** The form's Head to start on: the person's first head (Head lists) that is offered, else none. */
export function defaultSalaryHead(person: SalaryPerson | null | undefined, heads: SalaryHead[]): number | null {
  const offered = new Set(heads.map((h) => h.user_id))
  return person?.head_ids?.find((id) => offered.has(id)) ?? null
}

const rupee2Format = new Intl.NumberFormat('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

/** "Bal(-) 1,87,935.00" while we owe them, "Bal(+) …" when they hold cash, "Bal 0.00" when settled. */
export function cashBalanceLabel(balance: string | number): string {
  const n = Number(balance)
  if (!Number.isFinite(n)) return `Bal ${balance}`
  const amount = rupee2Format.format(Math.abs(n))
  if (n < 0) return `Bal(-) ${amount}`
  if (n > 0) return `Bal(+) ${amount}`
  return `Bal ${amount}`
}

export interface SalaryBoxText {
  period: string
  total: string
  // Null when the viewer may not see the person's balance.
  balance: string | null
}

/**
 * Cash Management's green box (the legacy screen): "01-Dec-2026 to
 * 17-Dec-2026", "Salary = 1,87,944.00", "(RABI => Bal(-) 1,87,935.00)".
 * Null when there is nothing to show: not a salary person, or no period saved yet.
 */
export function salaryBoxText(summary: CashSalarySummary | null | undefined): SalaryBoxText | null {
  if (!summary?.is_salary_person || !summary.period) return null
  const p = summary.period
  return {
    period: `${formatDateOnly(p.from_date)} to ${formatDateOnly(p.to_date)}`,
    total: `Salary = ${rupee2Format.format(Number(p.total_salary))}`,
    balance: summary.cash_balance === null ? null : `${summary.name} => ${cashBalanceLabel(summary.cash_balance)}`,
  }
}

/** The legacy Total Salary cell: "30 × 951 = 28,530". */
export function totalFormula(row: Pick<SalaryDetail, 'working_days' | 'per_day_salary' | 'total_salary'>): string {
  return `${row.working_days} × ${formatRupees(row.per_day_salary)} = ${formatRupees(row.total_salary)}`
}

export function formatPercentage(value: string | number): string {
  const n = Number(value)
  return Number.isFinite(n) ? String(n) : String(value)
}

// ---- filters -------------------------------------------------------------------

export type ActiveFilter = 'all' | 'yes' | 'no'

function contains(haystack: string | number | null | undefined, needle: string): boolean {
  const n = needle.trim().toLowerCase()
  return !n || String(haystack ?? '').toLowerCase().includes(n)
}

export interface SalaryComponentFilters {
  name: string
  percentage: string
  active: ActiveFilter
}

/** Active only on opening (2026-12-08: every status filter starts on Active). */
export function defaultComponentFilters(): SalaryComponentFilters {
  return { name: '', percentage: '', active: 'yes' }
}

export function filterComponents(rows: SalaryComponent[], f: SalaryComponentFilters): SalaryComponent[] {
  return rows.filter(
    (c) =>
      contains(c.component_name, f.name) &&
      contains(formatPercentage(c.percentage), f.percentage) &&
      (f.active === 'all' || c.is_active === (f.active === 'yes')),
  )
}

export interface SalaryDetailFilters {
  employee_id: number | ''
  salary_component_id: number | ''
  // From Date on or after / To Date on or before.
  from_date: string
  to_date: string
  working_days: string
  leave_days: string
  per_day_salary: string
  total_salary: string
}

export function defaultDetailFilters(): SalaryDetailFilters {
  return {
    employee_id: '',
    salary_component_id: '',
    from_date: '',
    to_date: '',
    working_days: '',
    leave_days: '',
    per_day_salary: '',
    total_salary: '',
  }
}

export function filterDetails(rows: SalaryDetail[], f: SalaryDetailFilters): SalaryDetail[] {
  return rows.filter(
    (d) =>
      (f.employee_id === '' || d.employee_id === f.employee_id) &&
      (f.salary_component_id === '' || d.salary_component_id === f.salary_component_id) &&
      (!f.from_date || d.from_date >= f.from_date) &&
      (!f.to_date || d.to_date <= f.to_date) &&
      contains(d.working_days, f.working_days) &&
      contains(d.leave_days, f.leave_days) &&
      contains(d.per_day_salary, f.per_day_salary) &&
      contains(Number(d.total_salary), f.total_salary),
  )
}

export interface SalaryGivenFilters {
  employee_id: number | ''
  from_date: string
  to_date: string
  amount: string
  remarks: string
}

export function defaultGivenFilters(): SalaryGivenFilters {
  return { employee_id: '', from_date: '', to_date: '', amount: '', remarks: '' }
}

export function filterGiven(rows: SalaryGiven[], f: SalaryGivenFilters): SalaryGiven[] {
  return rows.filter(
    (g) =>
      (f.employee_id === '' || g.employee_id === f.employee_id) &&
      (!f.from_date || g.given_date >= f.from_date) &&
      (!f.to_date || g.given_date <= f.to_date) &&
      contains(Number(g.amount), f.amount) &&
      contains(g.remarks, f.remarks),
  )
}

/** Σ of a money column, to 2 decimals (paise as integers, no float drift). */
export function sumRupees(values: (string | number)[]): number {
  return values.reduce<number>((sum, v) => sum + Math.round(Number(v) * 100), 0) / 100
}

// ---- columns (never rename a table or column key once released) ------------------

export const SALARY_COMPONENT_COLUMNS: DataTableColumn<SalaryComponent>[] = [
  { key: 'component_name', label: 'Component Name', locked: true },
  { key: 'percentage', label: 'Percentage', align: 'right' },
  { key: 'is_active', label: 'Is Active' },
  { key: 'component_id', label: 'Actions', pinned: 'end' },
]

export const SALARY_DETAIL_COLUMNS: DataTableColumn<SalaryDetail>[] = [
  { key: 'employee_name', label: 'Employee Name', locked: true },
  { key: 'salary_type', label: 'Salary Type' },
  // 2026-12-17: the head the period's cash entry goes to (blank on older periods).
  { key: 'head_name', label: 'Head' },
  { key: 'from_date', label: 'From Date' },
  { key: 'to_date', label: 'To Date' },
  { key: 'working_days', label: 'No Of Working Days', align: 'right' },
  { key: 'leave_days', label: 'No Of Leave Days', align: 'right' },
  { key: 'per_day_salary', label: 'Per Day Salary', align: 'right' },
  { key: 'total_salary', label: 'Total Salary', align: 'right' },
  { key: 'salary_id', label: 'Actions', pinned: 'end' },
]

export const SALARY_GIVEN_COLUMNS: DataTableColumn<SalaryGiven>[] = [
  { key: 'employee_name', label: 'Employee Name', locked: true },
  { key: 'given_date', label: 'Date' },
  { key: 'amount', label: 'Amount', align: 'right' },
  { key: 'remarks', label: 'Remarks' },
  { key: 'source', label: 'Source' },
  { key: 'given_id', label: 'Actions', pinned: 'end' },
]

export function sourceLabel(row: Pick<SalaryGiven, 'source' | 'cash_txn_id'>): string {
  return row.source === 'CASH' ? `Cash entry #${row.cash_txn_id ?? '—'}` : 'Entered here'
}

// ---- CSV --------------------------------------------------------------------------

function csvCell(value: string): string {
  return /[",\r\n]/.test(value) ? `"${value.replace(/"/g, '""')}"` : value
}

type Field<T> = { col: string; header: string; value: (row: T) => string }

function toCsv<T>(rows: T[], fields: Field<T>[], keys?: string[] | null): string {
  const arranged = arrangeFields(fields, keys)
  const lines = [arranged.map((f) => f.header), ...rows.map((row) => arranged.map((f) => f.value(row)))]
  return '﻿' + lines.map((line) => line.map(csvCell).join(',')).join('\r\n')
}

export function componentsCsv(rows: SalaryComponent[], keys?: string[] | null): string {
  return toCsv(
    rows,
    [
      { col: 'component_name', header: 'Component Name', value: (c) => c.component_name },
      { col: 'percentage', header: 'Percentage', value: (c) => formatPercentage(c.percentage) },
      { col: 'is_active', header: 'Is Active', value: (c) => (c.is_active ? 'Active' : 'Inactive') },
    ],
    keys,
  )
}

export function detailsCsv(rows: SalaryDetail[], keys?: string[] | null): string {
  return toCsv(
    rows,
    [
      { col: 'employee_name', header: 'Employee Name', value: (d) => d.employee_name ?? '' },
      { col: 'salary_type', header: 'Salary Type', value: (d) => d.salary_type ?? '' },
      { col: 'head_name', header: 'Head', value: (d) => d.head_name ?? '' },
      { col: 'from_date', header: 'From Date', value: (d) => formatDateOnly(d.from_date) },
      { col: 'to_date', header: 'To Date', value: (d) => formatDateOnly(d.to_date) },
      { col: 'working_days', header: 'No Of Working Days', value: (d) => String(d.working_days) },
      { col: 'leave_days', header: 'No Of Leave Days', value: (d) => String(d.leave_days) },
      { col: 'per_day_salary', header: 'Per Day Salary', value: (d) => String(d.per_day_salary) },
      { col: 'total_salary', header: 'Total Salary', value: (d) => String(Number(d.total_salary)) },
    ],
    keys,
  )
}

export function givenCsv(rows: SalaryGiven[], keys?: string[] | null): string {
  return toCsv(
    rows,
    [
      { col: 'employee_name', header: 'Employee Name', value: (g) => g.employee_name ?? '' },
      { col: 'given_date', header: 'Date', value: (g) => formatDateOnly(g.given_date) },
      { col: 'amount', header: 'Amount', value: (g) => String(Number(g.amount)) },
      { col: 'remarks', header: 'Remarks', value: (g) => g.remarks ?? '' },
      { col: 'source', header: 'Source', value: (g) => sourceLabel(g) },
    ],
    keys,
  )
}
