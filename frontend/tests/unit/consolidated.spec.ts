import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ConsolidatedReportPrint from '@/components/reports/ConsolidatedReportPrint.vue'
import ConsolidatedReportView from '@/views/ConsolidatedReportView.vue'
import DataTable from '@/components/ui/DataTable.vue'
import {
  chronological,
  CONSOLIDATED_COLUMNS,
  consolidatedCsv,
  consolidatedUserLabel,
  fetchAllConsolidated,
  figure,
  FULL_PAGE_SIZE,
  netTotals,
  type ConsolidatedSectionData,
} from '@/lib/consolidated'
import type { ConsolidatedQuery, ConsolidatedResult, ConsolidatedRow, UserDetailListItem } from '@/types'

// Consolidated Reports as the legacy screen (2026-12-22). The figures are the
// legacy screenshots' own: ANNAPOORANI, METAL.

vi.mock('@/lib/columnPrefsApi', () => ({
  createColumnPrefsApi: () => ({ list: async () => ({}), save: vi.fn(), reset: vi.fn() }),
}))

function row(overrides: Partial<ConsolidatedRow> = {}): ConsolidatedRow {
  return {
    stock_id: 1, source: 'stock_in', entry_type: 'NORMAL', stock_type: 'IN', grams: '250.2600', touch: '99.9000',
    purity: '250.0100', waste_value: '0.0000', added_at: '2026-05-30T16:37:00', remarks: null, item_id: 3, item_name: 'METAL',
    given_by_name: 'ANNAPOORANI', given_to_name: 'NIHAA(RAMESH)', no_of_pcs: null, item_remarks: '1ST INVEST 29/05/26',
    ob_purity: 0, cb_purity: -250.01, ...overrides,
  }
}
const first = row()
const second = row({ stock_id: 4164, grams: '50.0000', touch: '100.0000', purity: '50.0000', item_remarks: 'NEW INVEST 55.542', added_at: '2026-06-14T11:00:00', ob_purity: -250.01, cb_purity: -300.01 })
const section: ConsolidatedSectionData = {
  headName: null, out: [], in: [second, first],
  summary: { out: { grams: 0, purity: 0, wastage: 0 }, in: { grams: 300.26, purity: 300.01, wastage: 0 } },
}
const result = (s: ConsolidatedSectionData): ConsolidatedResult => ({
  summary: s.summary,
  out_details: { total_count: s.out.length, page_no: 1, page_size: 50, records: s.out },
  in_details: { total_count: s.in.length, page_no: 1, page_size: 50, records: s.in },
})
const person = (o: Partial<UserDetailListItem>) =>
  ({ id: 7, name: 'ANNAPOORANI', type: 'INVEST', phone_number: '9943766646', category_name: 'PURITY', purity: '-300.010', gm: '-300.260', ...o }) as UserDetailListItem

beforeEach(() => setActivePinia(createPinia()))

describe('figures', () => {
  it('writes figures the legacy way and totals OUT − IN', () => {
    expect(['250.0100', 0, '-0.0001', null, '1234.5678'].map(figure)).toEqual(['250.01', '0', '0', '', '1234.568'])
    expect(netTotals(section.summary.out, section.summary.in)).toEqual({ grams: -300.26, purity: -300.01, wastage: 0 })
  })

  it('names a user with role, phone and balance, the balance only when it may be seen', () => {
    expect(consolidatedUserLabel(person({}))).toBe('ANNAPOORANI(INVEST, 9943766646) ==> P = -300.01')
    expect(consolidatedUserLabel(person({ category_name: 'GRAMS' }))).toBe('ANNAPOORANI(INVEST, 9943766646) ==> G = -300.26')
    expect(consolidatedUserLabel(person({ purity: undefined, gm: undefined }))).toBe('ANNAPOORANI(INVEST, 9943766646)')
  })

  it('lists both sides oldest first', () => {
    const out = row({ stock_id: 9, source: 'stock', added_at: '2026-06-01T10:00:00' })
    expect(chronological({ out: [out], in: [second, first] }).map((l) => [l.direction, l.row.stock_id])).toEqual([['in', 1], ['out', 9], ['in', 4164]])
  })
})

it('collects every page of both sides', async () => {
  const full = Array.from({ length: FULL_PAGE_SIZE }, (_, i) => row({ stock_id: i }))
  const fetch = vi.fn(async (q: ConsolidatedQuery) => result({ ...section, in: q.page_no_in === 1 ? full : [second], out: q.page_no_out === 1 ? [first] : [] }))
  const all = await fetchAllConsolidated(fetch, { item_id: [3, 5] }, 'HEAD A')
  expect([all.headName, all.out.length, all.in.length]).toEqual(['HEAD A', 1, FULL_PAGE_SIZE + 1])
  expect(fetch.mock.calls.map(([q]) => [q.item_id, q.page_no_out, q.page_no_in])).toEqual([[[3, 5], 1, 1], [[3, 5], 2, 2]])
})

it('exports the dates, Out, In and the totals, for the shown columns', () => {
  const columns = CONSOLIDATED_COLUMNS.filter((c) => ['print', 'sno', 'stock_id', 'item_name', 'cb_purity'].includes(c.key))
  expect(consolidatedCsv([section], columns, { fromDate: '2026-05-01', exportedOn: 'NOW' }).split('\n')).toEqual([
    '"From Date:","01-May-2026","To Date:","","Exported On:","NOW"',
    '"Out"', '"Sno.","ID","Item Name","Closing Balance"',
    '"In"', '"Sno.","ID","Item Name","Closing Balance"',
    '"1","4164","METAL (NEW INVEST 55.542)","-300.01"',
    '"2","1","METAL (1ST INVEST 29/05/26)","-250.01"',
    '"OUT","Grams :","0","Purity :","0","Wastage :","0"',
    '"TOTAL","Grams :","-300.26","Purity :","-300.01","Wastage :","0"',
    '"IN","Grams :","300.26","Purity :","300.01","Wastage :","0"',
  ])
})

it('heads the figure columns with one short name each, and keeps them narrow', () => {
  const narrow = CONSOLIDATED_COLUMNS.filter((c) => c.narrow)
  expect(narrow.map((c) => c.label)).toEqual(['Grams', 'Touch', 'Wastage', 'Purity', 'Opening Balance', 'Closing Balance'])
  expect(CONSOLIDATED_COLUMNS.some((c) => c.label.includes('/'))).toBe(false)
  const table = mount(DataTable, { props: { columns: CONSOLIDATED_COLUMNS as never, rows: [] } })
  const heads = table.findAll('th')
  for (const [i, column] of CONSOLIDATED_COLUMNS.entries()) {
    expect(heads[i]!.element.style.width).toBe(column.narrow ?? '')
    expect(heads[i]!.classes().includes('whitespace-nowrap')).toBe(!column.narrow)
  }
})

describe('the documents', () => {
  const out = row({ stock_id: 9, source: 'stock', added_at: '2026-06-01T10:00:00', item_name: 'GOLD', item_remarks: null })
  const print = (kind: 'nihaa' | 'customer' | 'screen') =>
    mount(ConsolidatedReportPrint, {
      props: { kind, companyName: 'NIHAA JEWELS', userName: 'ANNAPOORANI', printedAt: 'NOW', sections: [{ ...section, out: [out] }], columns: CONSOLIDATED_COLUMNS },
      global: { stubs: { teleport: true } },
    })

  it('Nihaa Customer Report: one list, IN in red', () => {
    const doc = print('nihaa')
    expect(doc.findAll('th').map((th) => th.text())).toEqual(['Date', 'Item Name', 'Issue & Received', 'Grams', 'Touch', 'Purity', 'OB', 'CB'])
    const lines = doc.findAll('tbody tr')
    expect(lines.map((tr) => tr.classes().includes('crp-in'))).toEqual([true, false, true])
    expect(lines[0]!.findAll('td').map((td) => td.text())).toEqual([
      '30-May-2026 04:37 PM', 'METAL (1ST INVEST 29/05/26)', 'ANNAPOORANI <=> NIHAA(RAMESH)', '250.26', '99.9', '250.01', '0', '-250.01',
    ])
  })

  it('Customer Report: OUT fills the left, IN the right, under their own headings', () => {
    const doc = print('customer')
    expect(doc.findAll('th')).toHaveLength(18)
    expect(doc.findAll('th').slice(3, 7).map((th) => th.text())).toEqual(['Grams', 'Touch', 'Wastage', 'Purity'])
    const [inLine, outLine] = doc.findAll('tbody tr').map((tr) => tr.findAll('td').map((td) => td.text()))
    expect(inLine!.slice(0, 8).join('')).toBe('')
    expect(inLine!.slice(8, 14)).toEqual(['0', '-250.01', '30-May-2026 04:37 PM', 'METAL (1ST INVEST 29/05/26)', '', '250.26'])
    expect(outLine!.slice(0, 2)).toEqual(['01-Jun-2026 10:00 AM', 'GOLD'])
    expect(outLine!.slice(10).join('')).toBe('')
  })

  it('Print: the company, the name, Out, In and the totals', () => {
    const doc = print('screen')
    expect(doc.find('header').text()).toContain('NIHAA JEWELS')
    expect(doc.find('header').text()).toContain('Name : ANNAPOORANI')
    expect(doc.findAll('h2').map((h) => h.text())).toEqual(['Out :', 'In :'])
    expect(doc.findAll('tbody').map((b) => b.findAll('tr').length)).toEqual([1, 2])
    expect(doc.find('.crp-totals').text()).toContain('-300.26')
  })
})

describe('the page', () => {
  async function open(heads?: { id: number; name: string }[]) {
    const fetch = vi.fn(async (_q: ConsolidatedQuery) => result(section))
    const wrapper = mount(ConsolidatedReportView, {
      props: {
        heads,
        source: {
          fetch,
          companyApi: { get: async () => ({ data: { setting_value: 'NIHAA JEWELS' } }) } as never,
          loadUsers: async () => [person({})],
          loadItems: async () => [{ item_id: 3, item_name: 'METAL' }, { item_id: 5, item_name: 'FITEM(RING)' }] as never,
        },
      },
      global: { stubs: { teleport: true } },
    })
    await flushPromises()
    return { wrapper, fetch }
  }
  type Page = Awaited<ReturnType<typeof open>>['wrapper']
  async function pickOption(wrapper: Page, field: string, name: string) {
    if (!wrapper.findAll('[role="option"]').length) await wrapper.find(field).trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().startsWith(name))!.trigger('click')
    await flushPromises()
  }
  const reportButtons = (wrapper: Page) =>
    wrapper.findAll('button').filter((b) => ['Nihaa Customer Report', 'Print', 'Customer Report', 'Export'].includes(b.text()))

  it('has only the legacy fields and buttons', async () => {
    const { wrapper } = await open()
    expect(wrapper.find('h1').text()).toBe('Consolidated Reports')
    expect(wrapper.findAll('label').map((l) => l.text())).toEqual(['Users :', 'Items', 'From Date', 'To Date'])
    const buttons = wrapper.findAll('button').map((b) => b.text())
    for (const name of ['Nihaa Customer Report', 'Print', 'Customer Report', 'Export']) expect(buttons).toContain(name)
    for (const name of ['Search', 'Clear']) expect(buttons).not.toContain(name)
  })

  it('opens empty, loads once an item is chosen, and empties when it is cleared', async () => {
    const { wrapper, fetch } = await open()
    await wrapper.find('#consolidated_from').setValue('01-12-2026')
    await wrapper.find('#consolidated_from').trigger('blur')
    await flushPromises()
    expect(fetch).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Choose a user or an item to see the report.')
    expect(wrapper.find('[data-testid="consolidated-totals"]').exists()).toBe(false)
    expect(reportButtons(wrapper).map((b) => b.attributes('disabled') !== undefined)).toEqual([true, true, true, true])

    await pickOption(wrapper, '#consolidated_items', 'METAL')
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).toContain('Total: 2')
    // The totals once, below the tables.
    expect(wrapper.findAll('[data-testid^="consolidated-"]').map((e) => e.attributes('data-testid')))
      .toEqual(['consolidated-section', 'consolidated-out', 'consolidated-in', 'consolidated-totals'])
    expect(reportButtons(wrapper).some((b) => b.attributes('disabled') !== undefined)).toBe(false)

    await pickOption(wrapper, '#consolidated_items', 'METAL')
    expect(fetch).toHaveBeenCalledTimes(1)
    expect(wrapper.find('[data-testid="consolidated-totals"]').exists()).toBe(false)
  })

  it('loads for a chosen user alone', async () => {
    const { wrapper, fetch } = await open()
    await pickOption(wrapper, '#consolidated_user', 'ANNAPOORANI')
    expect(fetch.mock.calls.map(([q]) => [q.user_id, q.item_id])).toEqual([[7, undefined]])
  })

  it('takes several items and follows the filters without a Search', async () => {
    const { wrapper, fetch } = await open()
    await wrapper.find('#consolidated_items').trigger('click')
    for (const name of ['METAL', 'FITEM(RING)']) {
      await wrapper.findAll('[role="option"]').find((o) => o.text() === name)!.trigger('click')
    }
    await flushPromises()
    expect(fetch.mock.lastCall![0].item_id).toEqual([3, 5])
  })

  it('drops an answer to filters that have since changed', async () => {
    const { wrapper, fetch } = await open()
    let answerLate = (_: ConsolidatedResult) => {}
    fetch.mockImplementationOnce(() => new Promise((resolve) => { answerLate = resolve }))
    await wrapper.find('#consolidated_items').trigger('click')
    const options = () => wrapper.findAll('[role="option"]')
    await options()[0]!.trigger('click')
    await options()[1]!.trigger('click')
    await flushPromises()
    answerLate(result({ ...section, in: [], summary: { ...section.summary, in: { grams: 999, purity: 999, wastage: 0 } } }))
    await flushPromises()
    expect(wrapper.text()).not.toContain('999')
    expect(wrapper.text()).toContain('Total: 2')
  })

  it('shows one section per head in the console, without row receipts', async () => {
    const { wrapper, fetch } = await open([{ id: 1, name: 'HEAD A' }, { id: 2, name: 'HEAD B' }])
    expect(fetch).not.toHaveBeenCalled()
    await pickOption(wrapper, '#consolidated_items', 'METAL')
    expect(wrapper.findAll('[data-testid="consolidated-section"] > h2').map((h) => h.text())).toEqual(['HEAD A', 'HEAD B'])
    expect(fetch.mock.calls.map(([q]) => q.head_id)).toEqual([1, 2])
    expect(wrapper.find('[aria-label^="Print transaction"]').exists()).toBe(false)
  })
})
