import { describe, expect, it } from 'vitest'
import { cashTypeBadge } from '@/lib/cashTxnTypes'
import {
  calendarDays,
  cashBalanceLabel,
  componentsCsv,
  defaultComponentFilters,
  defaultDetailFilters,
  defaultGivenFilters,
  defaultSalaryHead,
  detailsCsv,
  filterComponents,
  filterDetails,
  filterGiven,
  formatRupees,
  givenCsv,
  leaveableDays,
  perDayFromBasic,
  salaryBoxText,
  salaryPreview,
  sourceLabel,
  sumRupees,
  totalFormula,
} from '@/lib/salary'
import type { CashSalarySummary, SalaryComponent, SalaryDetail, SalaryGiven, SalaryPerson } from '@/types'

// Salary (agreed 2026-12-10): the same rules as App\Support\SalaryRules.

describe('pay rules', () => {
  it('works a per-day salary out from the monthly basic: ÷ 30.5, rounded half up', () => {
    expect(perDayFromBasic(17000)).toBe(557) // 557.38
    expect(perDayFromBasic(30000)).toBe(984) // 983.6
    expect(perDayFromBasic(9150)).toBe(300)
    expect(perDayFromBasic(26000)).toBe(852) // 852.46
    expect(perDayFromBasic(61)).toBe(2)
    expect(perDayFromBasic(0)).toBe(0)
    expect(perDayFromBasic(Number.NaN)).toBe(0)
  })

  it('counts the days of a period, both ends included', () => {
    expect(calendarDays('2026-11-01', '2026-11-30')).toBe(30)
    expect(calendarDays('2026-08-01', '2026-10-31')).toBe(92)
    expect(calendarDays('2026-11-19', '2026-11-30')).toBe(12)
    expect(calendarDays('2026-12-01', '2026-12-01')).toBe(1)
    expect(calendarDays('2026-12-05', '2026-12-01')).toBeNull()
    expect(calendarDays('', '2026-12-01')).toBeNull()
  })

  it('never counts a Sunday as a possible leave day', () => {
    // November 2026 has five Sundays (1, 8, 15, 22, 29).
    expect(leaveableDays('2026-11-01', '2026-11-30')).toBe(25)
    expect(leaveableDays('2026-11-29', '2026-11-29')).toBe(0)
    // Mon 30 Nov to Sat 5 Dec: no Sunday.
    expect(leaveableDays('2026-11-30', '2026-12-05')).toBe(6)
  })

  it('previews working days and the total as the server will save them', () => {
    expect(salaryPreview('2026-11-01', '2026-11-30', 2, 935)).toEqual({
      calendarDays: 30,
      leaveableDays: 25,
      workingDays: 28,
      total: 26180,
    })
    // The legacy row: 1-Dec to 5-Dec at 951 = 4755.
    expect(salaryPreview('2026-12-01', '2026-12-05', 0, 951)?.total).toBe(4755)
    // Leave beyond the non-Sundays is capped in the preview (the form refuses it).
    expect(salaryPreview('2026-11-29', '2026-11-29', 3, 100)?.workingDays).toBe(1)
    expect(salaryPreview('2026-12-05', '2026-12-01', 0, 100)).toBeNull()
  })
})

describe('display', () => {
  it('formats rupees with Indian grouping and paise only when there are any', () => {
    expect(formatRupees(28530)).toBe('28,530')
    expect(formatRupees('11803.20')).toBe('11,803.2')
    expect(formatRupees('100000.00')).toBe('1,00,000')
    expect(formatRupees(null)).toBe('—')
  })

  it('shows the total the legacy way', () => {
    expect(totalFormula({ working_days: 30, per_day_salary: 951, total_salary: '28530.00' })).toBe('30 × 951 = 28,530')
  })

  it('adds money without float drift', () => {
    expect(sumRupees(['0.10', '0.20', '27500.00'])).toBe(27500.3)
  })

  it('names where a payment came from', () => {
    expect(sourceLabel({ source: 'CASH', cash_txn_id: 42 })).toBe('Cash entry #42')
    expect(sourceLabel({ source: 'MANUAL', cash_txn_id: null })).toBe('Entered here')
  })
})

const component = (over: Partial<SalaryComponent>): SalaryComponent => ({
  component_id: 1,
  component_name: 'BONUS',
  percentage: '10.00',
  is_active: true,
  created_at: null,
  updated_at: null,
  ...over,
})

const detail = (over: Partial<SalaryDetail>): SalaryDetail => ({
  salary_id: 1,
  employee_id: 10,
  employee_name: 'SUDHA',
  salary_component_id: 4,
  salary_type: 'BASIC SALARY',
  head_id: 2,
  head_name: 'HEAD_A',
  cash_txn_id: 55,
  from_date: '2026-11-01',
  to_date: '2026-11-30',
  working_days: 30,
  leave_days: 0,
  per_day_salary: 935,
  total_salary: '28050.00',
  added_by_name: 'Admin',
  created_at: null,
  ...over,
})

const given = (over: Partial<SalaryGiven>): SalaryGiven => ({
  given_id: 1,
  employee_id: 10,
  employee_name: 'SUDHA',
  given_date: '2026-12-09',
  amount: '27500.00',
  remarks: 'SAL',
  source: 'MANUAL',
  cash_txn_id: null,
  added_by_name: 'Admin',
  created_at: null,
  ...over,
})

describe('filters', () => {
  it('opens Salary Components on active ones only', () => {
    const rows = [component({ component_id: 1 }), component({ component_id: 2, component_name: 'OT', is_active: false })]
    expect(filterComponents(rows, defaultComponentFilters()).map((c) => c.component_id)).toEqual([1])
    expect(filterComponents(rows, { ...defaultComponentFilters(), active: 'all' })).toHaveLength(2)
    expect(filterComponents(rows, { name: 'o', percentage: '', active: 'all' }).map((c) => c.component_name)).toEqual(['BONUS', 'OT'])
    expect(filterComponents(rows, { name: '', percentage: '10', active: 'all' })).toHaveLength(2)
  })

  it('filters Salary Details by person, type and dates', () => {
    const rows = [
      detail({ salary_id: 1 }),
      detail({ salary_id: 2, employee_id: 11, from_date: '2026-12-01', to_date: '2026-12-05', working_days: 5 }),
      detail({ salary_id: 3, salary_component_id: 1 }),
    ]
    const f = defaultDetailFilters()
    expect(filterDetails(rows, f)).toHaveLength(3)
    expect(filterDetails(rows, { ...f, employee_id: 11 }).map((d) => d.salary_id)).toEqual([2])
    expect(filterDetails(rows, { ...f, salary_component_id: 1 }).map((d) => d.salary_id)).toEqual([3])
    expect(filterDetails(rows, { ...f, from_date: '2026-12-01' }).map((d) => d.salary_id)).toEqual([2])
    expect(filterDetails(rows, { ...f, to_date: '2026-11-30' }).map((d) => d.salary_id)).toEqual([1, 3])
    expect(filterDetails(rows, { ...f, total_salary: '28050' })).toHaveLength(3)
  })

  it('filters Salary Given Details by person, date range, amount and remarks', () => {
    const rows = [given({ given_id: 1 }), given({ given_id: 2, given_date: '2026-11-30', remarks: 'NOV RENT', amount: '12000.00' })]
    const f = defaultGivenFilters()
    expect(filterGiven(rows, { ...f, remarks: 'rent' }).map((g) => g.given_id)).toEqual([2])
    expect(filterGiven(rows, { ...f, from_date: '2026-12-01' }).map((g) => g.given_id)).toEqual([1])
    expect(filterGiven(rows, { ...f, amount: '12000' }).map((g) => g.given_id)).toEqual([2])
  })
})

describe('CSV', () => {
  it('writes the usual file, or only the shown columns in order', () => {
    const lines = (csv: string) => csv.replace(/^﻿/, '').split('\r\n')
    expect(lines(componentsCsv([component({})]))).toEqual(['Component Name,Percentage,Is Active', 'BONUS,10,Active'])
    expect(lines(detailsCsv([detail({})], ['total_salary', 'employee_name']))).toEqual(['Total Salary,Employee Name', '28050,SUDHA'])
    expect(lines(givenCsv([given({ remarks: 'SAL, NOV' })]))[1]).toBe('SUDHA,09-Dec-2026,27500,"SAL, NOV",Entered here')
  })

  it('has a Head column after Salary Type, blank on periods saved before the cash link', () => {
    const lines = (csv: string) => csv.replace(/^﻿/, '').split('\r\n')
    const [header, row, legacy] = lines(detailsCsv([detail({}), detail({ head_id: null, head_name: null, cash_txn_id: null })]))
    expect(header).toBe('Employee Name,Salary Type,Head,From Date,To Date,No Of Working Days,No Of Leave Days,Per Day Salary,Total Salary')
    expect(row).toBe('SUDHA,BASIC SALARY,HEAD_A,01-Nov-2026,30-Nov-2026,30,0,935,28050')
    expect(legacy).toBe('SUDHA,BASIC SALARY,,01-Nov-2026,30-Nov-2026,30,0,935,28050')
  })
})

// Salary Details -> Cash Management (agreed 2026-12-17).
describe('cash link', () => {
  const person = (over: Partial<SalaryPerson>): SalaryPerson => ({
    user_id: 10,
    name: 'SUDHA',
    user_name: 'sudha',
    is_active: true,
    per_day_salary: 935,
    monthly_basic_salary: null,
    ...over,
  })
  const heads = [
    { user_id: 2, name: 'HEAD_A' },
    { user_id: 3, name: 'HEAD_B' },
  ]

  it("starts the form's Head on the person's first head that is offered", () => {
    expect(defaultSalaryHead(person({ head_ids: [3, 2] }), heads)).toBe(3)
    // An inactive head isn't offered: the next one is used.
    expect(defaultSalaryHead(person({ head_ids: [9, 2] }), heads)).toBe(2)
    expect(defaultSalaryHead(person({ head_ids: [9] }), heads)).toBeNull()
    expect(defaultSalaryHead(person({ head_ids: [] }), heads)).toBeNull()
    expect(defaultSalaryHead(person({}), heads)).toBeNull()
    expect(defaultSalaryHead(null, heads)).toBeNull()
  })

  it('labels the balance as the legacy box does: Bal(-) while we owe them', () => {
    expect(cashBalanceLabel('-187935.00')).toBe('Bal(-) 1,87,935.00')
    expect(cashBalanceLabel(5000)).toBe('Bal(+) 5,000.00')
    expect(cashBalanceLabel('0.00')).toBe('Bal 0.00')
    expect(cashBalanceLabel('-0.5')).toBe('Bal(-) 0.50')
  })

  const summary = (over: Partial<CashSalarySummary>): CashSalarySummary => ({
    user_id: 10,
    name: 'RABI SAMANTA',
    is_salary_person: true,
    cash_balance: '-187935.00',
    period: { from_date: '2026-12-01', to_date: '2026-12-17', total_salary: '187944.00', salary_types: ['BASIC SALARY'] },
    ...over,
  })

  it('writes the green box lines', () => {
    expect(salaryBoxText(summary({}))).toEqual({
      period: '01-Dec-2026 to 17-Dec-2026',
      total: 'Salary = 1,87,944.00',
      balance: 'RABI SAMANTA => Bal(-) 1,87,935.00',
    })
    // A viewer who may not see the balance gets the period only.
    expect(salaryBoxText(summary({ cash_balance: null }))?.balance).toBeNull()
  })

  it('shows no box without a saved period, for someone who is not a salary person, or before loading', () => {
    expect(salaryBoxText(summary({ period: null }))).toBeNull()
    expect(salaryBoxText(summary({ is_salary_person: false }))).toBeNull()
    expect(salaryBoxText(null)).toBeNull()
  })

  it('tags the salary cash entry as an In entry', () => {
    expect(cashTypeBadge('SALARY')).toEqual({ label: 'Salary', class: cashTypeBadge('INCOME').class })
  })
})
