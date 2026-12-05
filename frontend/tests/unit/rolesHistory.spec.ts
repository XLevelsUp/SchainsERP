import { describe, expect, it } from 'vitest'
import { balanceSheetCsv, formatBalance, rolesHistoryCsv, rolesHistoryTitle } from '@/lib/rolesHistory'
import type { RolesHistoryResult, RolesHistoryRow } from '@/types'

// Roles History (2026-12-01): the number formats, the title and the CSV.

const row = (overrides: Partial<RolesHistoryRow>): RolesHistoryRow => ({
  user_id: 1,
  name: 'POLISH',
  role_id: 2,
  role_name: 'EMPLOYEE',
  category_name: 'BOTH',
  grams: '197.121',
  purity: '163.030',
  percent: '82.706',
  last_txn_date: '2026-12-01 15:48:00',
  is_outside_vendor: false,
  ...overrides,
})

describe('formatBalance', () => {
  it('shows up to 3 decimals without trailing zeros, like the legacy screen', () => {
    expect(formatBalance('163.030')).toBe('163.03')
    expect(formatBalance('0.000')).toBe('0')
    expect(formatBalance('437.1681', 4)).toBe('437.1681')
    expect(formatBalance('1294.596')).toBe('1294.596')
  })

  it('keeps the sign of a tiny negative (-0), which is why the user sits in IN', () => {
    expect(formatBalance('-0.000')).toBe('-0')
    expect(formatBalance('-21.152')).toBe('-21.152')
  })

  it('is blank for a column the user does not track', () => {
    expect(formatBalance(null)).toBe('')
    expect(formatBalance(undefined)).toBe('')
  })
})

describe('rolesHistoryTitle', () => {
  it('names the picked role, or all users', () => {
    expect(rolesHistoryTitle('EMPLOYEE')).toBe('Employee users')
    expect(rolesHistoryTitle('SALARY')).toBe('Salary users')
    expect(rolesHistoryTitle(null)).toBe('All users')
  })
})

describe('rolesHistoryCsv', () => {
  const result: RolesHistoryResult = {
    role: { id: 2, role: 'EMPLOYEE' },
    out: { rows: [row({}), row({ user_id: 3, name: 'FILING "S"', is_outside_vendor: true })], count: 2, grams: '339.2150', purity: '274.8030' },
    in: { rows: [row({ user_id: 4, name: 'BAPI', grams: '-21.152', purity: '-16.687', percent: '78.891' })], count: 1, grams: '-21.1520', purity: '-16.6870' },
    total: { grams: '318.0630', purity: '258.1160' },
  }

  it('lists both tables with a Side column, numbered per table, then the totals', () => {
    const lines = rolesHistoryCsv(result, true).split('\n')
    expect(lines[0]).toBe('"Side","S.No.","UserName","Role","Grams","Purity","Per(%)","Date","Outside Vendor"')
    expect(lines[1]).toBe('"OUT","1","POLISH","EMPLOYEE","197.121","163.030","82.706","2026-12-01 15:48:00","NO"')
    expect(lines[2]).toContain('"FILING ""S"""')
    expect(lines[2]).toContain('"YES"')
    expect(lines[3].startsWith('"IN","1","BAPI"')).toBe(true)
    expect(lines.slice(4)).toEqual([
      '"OUT TOTAL","","","","339.2150","274.8030"',
      '"IN TOTAL","","","","-21.1520","-16.6870"',
      '"TOTAL","","","","318.0630","258.1160"',
    ])
  })

  it('leaves Per(%) out without a role', () => {
    expect(rolesHistoryCsv({ ...result, role: null }, false).split('\n')[0]).not.toContain('Per(%)')
  })
})

describe('the Customers export (2026-12-02)', () => {
  it('has Name, Order Wgt and Pcs., no role, Per(%) or vendor column', () => {
    const customer = row({ name: 'RETAILER', grams: null, purity: '6.722', order_weight: '12.500', order_pcs: 3 })
    const csv = balanceSheetCsv(
      {
        out: { rows: [customer], count: 1, grams: '0.0000', purity: '6.7220', order_weight: '12.5000', order_pcs: 3 },
        in: { rows: [], count: 0, grams: '0.0000', purity: '0.0000', order_weight: '0.0000', order_pcs: 0 },
        total: { grams: '0.0000', purity: '6.7220', order_weight: '12.5000', order_pcs: 3 },
      },
      { withOrders: true },
    ).split('\n')
    expect(csv[0]).toBe('"Side","S.No.","Name","Grams","Purity","Order Wgt","Pcs.","Date"')
    expect(csv[1]).toBe('"OUT","1","RETAILER","","6.722","12.500","3","2026-12-01 15:48:00"')
    expect(csv.at(-1)).toBe('"TOTAL","","","0.0000","6.7220","12.5000","3"')
  })
})

describe('the Retailers export (2026-12-02)', () => {
  it('has Name, Phone, Purity and Cash Total, no Grams column', () => {
    const retailer = row({ name: 'AJITH ANNACHI', grams: null, purity: '3.612', phone_no: '8825791020', cash: '0.00' })
    const csv = balanceSheetCsv(
      {
        out: { rows: [retailer], count: 1, grams: '0.0000', purity: '3.6120', cash: '0.00' },
        in: { rows: [], count: 0, grams: '0.0000', purity: '0.0000', cash: '-200.00' },
        total: { grams: '0.0000', purity: '3.6120', cash: '-200.00' },
      },
      { withoutGrams: true, withPhone: true, withCash: true },
    ).split('\n')
    expect(csv[0]).toBe('"Side","S.No.","Name","Phone","Purity","Cash Total","Date"')
    expect(csv[1]).toBe('"OUT","1","AJITH ANNACHI","8825791020","3.612","0.00","2026-12-01 15:48:00"')
    expect(csv.at(-1)).toBe('"TOTAL","","","","3.6120","-200.00"')
  })
})

describe('the Employees figures (2026-12-02)', () => {
  it('shows Grams / Purity to 4 decimals and Per(%) to 1, like the legacy screen', () => {
    expect(formatBalance('96.5399', 4)).toBe('96.5399')
    expect(formatBalance('-0.0002', 4)).toBe('-0.0002')
    expect(formatBalance('105.2800', 4)).toBe('105.28')
    expect(formatBalance('86.061', 1)).toBe('86.1')
    expect(formatBalance('100.000', 1)).toBe('100')
    expect(formatBalance('60.000', 1)).toBe('60')
  })
})
