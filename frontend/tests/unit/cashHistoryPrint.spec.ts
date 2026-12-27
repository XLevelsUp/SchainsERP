import { afterEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import {
  CASH_HISTORY_COLUMNS,
  cashPrintColumns,
  cashPrintDateRange,
  cashPrintTotal,
  fetchAllCashHistory,
  formatPrintAmount,
  PRINT_PAGE_SIZE,
} from '@/lib/cashHistoryPrint'
import { cashTxnDetailsApi } from '@/lib/cashTxnDetailsApi'
import CashHistoryPrint from '@/components/cash-txn/CashHistoryPrint.vue'
import type { CashTxnHistoryPage, CashTxnHistoryRow } from '@/types'

// Cash Management's Print (agreed 2026-12-19): every Paid line, then every
// Received line on a new page, the table's shown columns (the legacy ones
// since 2026-12-26, Given To / Given By included), a total per section.

vi.mock('@/lib/cashTxnDetailsApi', () => ({
  cashTxnDetailsApi: { getOutHistory: vi.fn(), getInHistory: vi.fn() },
}))

const user = (user_id: number, name: string) => ({ user_id, name, user_name: name.toLowerCase() })
const HEAD = user(28, 'NIHAA(RAMESH)')

function row(over: Partial<CashTxnHistoryRow>): CashTxnHistoryRow {
  return {
    txn_id: 1,
    type: 'EXPENSE',
    amount: '100.00',
    remarks: null,
    payment_method: 'CASH_ON_HAND',
    remainder: null,
    remainder_at: null,
    is_hide: false,
    added_at: '2026-12-19 09:05:00',
    given_by_user: HEAD,
    given_to_user: user(33, 'RABI SAMANTA'),
    category: null,
    bank: null,
    ...over,
  }
}

function page(data: CashTxnHistoryRow[], current: number, last: number): CashTxnHistoryPage {
  return {
    data,
    links: { first: null, last: null, prev: null, next: null },
    meta: { current_page: current, from: 1, last_page: last, per_page: PRINT_PAGE_SIZE, to: data.length, total: data.length },
  } as CashTxnHistoryPage
}

afterEach(() => vi.clearAllMocks())

describe('print columns and cells', () => {
  it('prints the legacy columns in the legacy order, without the Hidden tick boxes', () => {
    expect(cashPrintColumns(CASH_HISTORY_COLUMNS, 'out').map((c) => c.label)).toEqual([
      'ID', 'Given To', 'Given By', 'Category', 'Source', 'Cash', 'Type', 'Remarks', 'Remainders', 'Added At',
    ])
  })

  it('follows the shown columns: hidden ones drop out, the order is kept', () => {
    const shown = CASH_HISTORY_COLUMNS.filter((c) => c.key !== 'added_at' && c.key !== 'category')
    expect(cashPrintColumns([shown[4]!, ...shown.slice(0, 4), ...shown.slice(5)], 'out').map((c) => c.key)).toEqual([
      'amount', 'txn_id', 'given_to', 'given_by', 'payment_method', 'type', 'remarks', 'remainder',
    ])
  })

  it('writes each cell as the screen does, with the date and time and two-decimal amounts', () => {
    const columns = cashPrintColumns(CASH_HISTORY_COLUMNS, 'out')
    const cells = (r: CashTxnHistoryRow) => Object.fromEntries(columns.map((c) => [c.key, c.text(r)]))

    expect(
      cells(row({ txn_id: 7, amount: '187944', remarks: '  salary  ', category: { category_id: 1, category_name: 'SALARY' } })),
    ).toEqual({
      txn_id: '7',
      given_to: 'RABI SAMANTA',
      given_by: 'NIHAA(RAMESH)',
      added_at: '19-Dec-2026 09:05 AM',
      type: 'Pay',
      category: 'SALARY',
      amount: '1,87,944.00',
      payment_method: 'Cash on hand',
      remarks: 'salary',
      remainder: '—',
    })
    expect(cells(row({ amnt_transfer_from_head: false })).payment_method).toBe('Recorded only')
    expect(cells(row({ payment_method: 'BANK', bank: { bank_id: 2, bank_name: 'SBI' } })).payment_method).toBe('SBI')
    expect(cells(row({ given_to_user: null })).given_to).toBe('—')
    expect(cells(row({ remainder: 'Collect', remainder_at: '2026-12-30' })).remainder).toBe('Collect 30-Dec-2026')
  })

  it('adds totals in paise and describes the dates', () => {
    expect(cashPrintTotal([row({ amount: '0.10' }), row({ amount: '0.20' }), row({ amount: 'x' })])).toBe(0.3)
    expect(formatPrintAmount(cashPrintTotal([]))).toBe('0.00')
    expect(cashPrintDateRange('2026-12-01', '2026-12-19')).toBe('01-Dec-2026 to 19-Dec-2026')
    expect(cashPrintDateRange('2026-12-01', '')).toBe('From 01-Dec-2026')
    expect(cashPrintDateRange('', '2026-12-19')).toBe('Up to 19-Dec-2026')
    expect(cashPrintDateRange()).toBe('All dates')
  })
})

describe('fetchAllCashHistory', () => {
  it('collects every page with the same filters', async () => {
    vi.mocked(cashTxnDetailsApi.getOutHistory)
      .mockResolvedValueOnce(page([row({ txn_id: 1 })], 1, 3))
      .mockResolvedValueOnce(page([row({ txn_id: 2 })], 2, 3))
      .mockResolvedValueOnce(page([row({ txn_id: 3 })], 3, 3))

    const rows = await fetchAllCashHistory('out', { head_id: 28, cash_user_id: 33, from_date: '2026-12-01' })

    expect(rows.map((r) => r.txn_id)).toEqual([1, 2, 3])
    expect(vi.mocked(cashTxnDetailsApi.getOutHistory).mock.calls.map(([q]) => q)).toEqual([1, 2, 3].map((p) => ({
      head_id: 28, cash_user_id: 33, from_date: '2026-12-01', per_page: PRINT_PAGE_SIZE, page: p,
    })))
    expect(cashTxnDetailsApi.getInHistory).not.toHaveBeenCalled()
  })

  it('reads Received from the In history', async () => {
    vi.mocked(cashTxnDetailsApi.getInHistory).mockResolvedValueOnce(page([], 1, 1))
    expect(await fetchAllCashHistory('in', { head_id: 28 })).toEqual([])
    expect(cashTxnDetailsApi.getInHistory).toHaveBeenCalledTimes(1)
  })
})

describe('CashHistoryPrint', () => {
  function mountPrint(paid: CashTxnHistoryRow[], received: CashTxnHistoryRow[], userName: string | null = 'RABI SAMANTA') {
    return mount(CashHistoryPrint, {
      props: {
        companyName: 'NIHAA JEWELS',
        headName: 'NIHAA(RAMESH)',
        userName,
        fromDate: '2026-12-01',
        toDate: '2026-12-19',
        printedAt: '19-Dec-2026 10:00 AM',
        columns: CASH_HISTORY_COLUMNS,
        paid,
        received,
      },
      global: { stubs: { teleport: true } },
    })
  }

  it('prints Paid first, then Received, each with its heading, lines and total', () => {
    const wrapper = mountPrint(
      [row({ txn_id: 5, amount: '1000.50' }), row({ txn_id: 4, amount: '9' })],
      [row({ txn_id: 6, type: 'INCOME', amount: '250', given_by_user: user(33, 'RABI SAMANTA'), given_to_user: HEAD })],
    )

    const sections = wrapper.findAll('section')
    expect(sections.map((s) => s.attributes('data-testid'))).toEqual(['cash-print-out', 'cash-print-in'])

    const paid = sections[0]!
    expect(paid.find('h1').text()).toBe('Cash history: Paid')
    expect(paid.find('header').text()).toContain('NIHAA JEWELS')
    expect(paid.find('header').text()).toContain('NIHAA(RAMESH) and RABI SAMANTA · 01-Dec-2026 to 19-Dec-2026 · 2 entries')
    expect(paid.find('header').text()).toContain('Printed 19-Dec-2026 10:00 AM')
    expect(paid.findAll('thead th').map((th) => th.text())).toEqual([
      'ID', 'Given To', 'Given By', 'Category', 'Source', 'Cash', 'Type', 'Remarks', 'Remainders', 'Added At',
    ])
    expect(paid.findAll('tbody tr').map((tr) => tr.find('td').text())).toEqual(['5', '4'])
    const total = paid.findAll('tfoot td').map((td) => td.text())
    expect(total.slice(0, 2)).toEqual(['Total Paid', '1,009.50'])
    expect(paid.find('tfoot td').attributes('colspan')).toBe('5')

    const received = sections[1]!
    expect(received.find('h1').text()).toBe('Cash history: Received')
    expect(received.findAll('thead th').map((th) => th.text())).toContain('Given By')
    expect(received.find('tbody tr').text()).toContain('RABI SAMANTA')
    expect(received.findAll('tfoot td').map((td) => td.text())).toContain('250.00')
  })

  it('says so when a section has no lines, and names every user when none is picked', () => {
    const wrapper = mountPrint([], [], null)
    const paid = wrapper.find('[data-testid="cash-print-out"]')
    expect(paid.find('header').text()).toContain('NIHAA(RAMESH), every user')
    expect(paid.find('tbody').text()).toBe('No paid lines.')
    expect(paid.find('tfoot').text()).toContain('0.00')
    expect(wrapper.find('[data-testid="cash-print-in"] tbody').text()).toBe('No received lines.')
  })
})
