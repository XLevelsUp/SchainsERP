import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import PurchaseGoldModal from '@/components/cash-txn/PurchaseGoldModal.vue'
import CashAutoEntryModal from '@/components/cash-txn/CashAutoEntryModal.vue'
import { purchaseGoldApi } from '@/lib/purchaseGoldApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { headStocksApi } from '@/lib/headStocksApi'
import { cashAutoEntryApi } from '@/lib/cashAutoEntryApi'
import { cashCategoriesApi } from '@/lib/cashCategoriesApi'
import { itemGramsHint } from '@/lib/ownItemBalances'
import PartyBalanceCards from '@/components/cash-txn/PartyBalanceCards.vue'

// Purchase Gold and Add Auto Entry, laid out as the legacy dialogs
// (2026-12-19). The fields sent to the server are unchanged.

vi.mock('@/lib/purchaseGoldApi', () => ({ purchaseGoldApi: { create: vi.fn(), correct: vi.fn() } }))
vi.mock('@/lib/userDetailsApi', () => ({ userDetailsApi: { get: vi.fn() } }))
vi.mock('@/lib/headStocksApi', () => ({ headStocksApi: { get: vi.fn() } }))
vi.mock('@/lib/cashAutoEntryApi', () => ({ cashAutoEntryApi: { create: vi.fn() } }))
vi.mock('@/lib/cashCategoriesApi', () => ({ cashCategoriesApi: { list: vi.fn() } }))

const HEAD = { user_id: 28, rak_cash_balance: 4013, rak_rtgs_balance: 0, grams_grand_total: 156.245, purity_grand_total: 1005.46, category_name: 'BOTH' }
const CUSTOMER = { user_id: 29, rak_cash_balance: 0, rak_rtgs_balance: 0, grams_grand_total: -78.6804, purity_grand_total: -70.551, category_name: 'BOTH' }

const items = [
  { item_id: 9, item_name: 'GOLD', default_touch: 92 },
  { item_id: 3, item_name: 'METAL', default_touch: 92 },
]

const mounted: VueWrapper[] = []
function track<T extends VueWrapper>(wrapper: T): T {
  mounted.push(wrapper)
  return wrapper
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(userDetailsApi.get).mockImplementation(async (id: number) => ({ user: id === 28 ? HEAD : CUSTOMER }) as never)
  vi.mocked(headStocksApi.get).mockResolvedValue({
    items: [{ item_id: 3, item_name: 'METAL', grams: 122.37, percentage: 0, purity: 0 }],
    totals: { grams: 122.37, purity: 0 },
    cash_balance: 4013,
    active_orders: 0,
  })
  vi.mocked(purchaseGoldApi.create).mockResolvedValue({} as never)
  vi.mocked(cashAutoEntryApi.create).mockResolvedValue([{ txn_id: 1 }] as never)
  vi.mocked(cashCategoriesApi.list).mockResolvedValue([])
})

afterEach(() => {
  mounted.splice(0).forEach((w) => w.unmount())
  vi.clearAllMocks()
  vi.useRealTimers()
})

// Label texts in document order, without the required "*".
function labels(wrapper: VueWrapper): string[] {
  return wrapper.findAll('label').map((l) => l.text().replace(/\s*\*$/, '').trim())
}

async function mountPurchaseGold() {
  const wrapper = track(
    mount(PurchaseGoldModal, {
      props: { headId: 28, headName: 'NIHAA(MITHUN)', customerId: 29, customerName: 'GOWTHAM', items: items as never, banks: [] },
      global: { plugins: [createPinia()], stubs: { teleport: true } },
    }),
  )
  await flushPromises()
  return wrapper
}

async function pickOption(wrapper: VueWrapper, selectId: string, text: string) {
  await wrapper.find(`#${selectId}`).trigger('click')
  const option = wrapper.findAll('[role="option"]').find((o) => o.text().includes(text))
  if (!option) throw new Error(`No option "${text}" in #${selectId}`)
  await option.trigger('click')
}

describe('Purchase Gold dialog (legacy layout)', () => {
  it('reads "HEAD to CUSTOMER :" with Cash / RTGS balance tables', async () => {
    const wrapper = await mountPurchaseGold()
    expect(wrapper.find('[data-testid="pg-parties"]').text()).toBe('NIHAA(MITHUN) to GOWTHAM :')
    const headers = wrapper.findAll('th').map((th) => th.text())
    expect(headers.slice(0, 6)).toEqual(['NIHAA(MITHUN)', 'Cash', 'RTGS', 'Total', 'Grams', 'Purity'])
    expect(headers).toContain('GOWTHAM')
    expect(headers).not.toContain('Hand Cash')
  })

  it('has the legacy fields in the legacy order, and no Remarks', async () => {
    const wrapper = await mountPurchaseGold()
    // The drop zone is a label too; leave it out.
    expect(labels(wrapper).filter((l) => !/drag/i.test(l)).slice(0, 11)).toEqual([
      'Total Cash',
      'Taken',
      'Amount Given To Purchaser',
      'Per Gram Cash',
      'Purity',
      'Taken Purity',
      'Touch',
      'Grams',
      'Taken Grams',
      'Photos',
      'Item',
    ])
    expect(wrapper.find('#remarks').exists()).toBe(false)
    expect((wrapper.find('#touch').element as HTMLInputElement).value).toBe('100')
    expect(wrapper.find('h3').text()).toBe('Amount Sources')
    expect(wrapper.find('[data-testid="pg-sources"] thead').text()).toContain('S.No.')
    // Close on the left, Save on the right.
    const footer = wrapper.findAll('form > div').at(-1)!
    expect(footer.findAll('button').map((b) => b.text())).toEqual(['Close', 'Save'])
  })

  it('shows the head\'s grams after each item and leaves Touch alone when one is picked', async () => {
    const wrapper = await mountPurchaseGold()
    expect(headStocksApi.get).toHaveBeenCalledWith(28)
    await pickOption(wrapper, 'item_id', 'METAL')
    expect(wrapper.find('#item_id').text()).toContain('METAL')
    expect(wrapper.find('#item_id').text()).toContain('122.370 g')
    expect((wrapper.find('#touch').element as HTMLInputElement).value).toBe('100')
  })

  it('works out purity and grams, and sends the same fields as before', async () => {
    const wrapper = await mountPurchaseGold()
    await wrapper.find('#total_cash').setValue('12237')
    await wrapper.find('#per_gram_cash').setValue('100')
    expect((wrapper.find('#purity').element as HTMLInputElement).value).toBe('122.37')
    expect((wrapper.find('#total_grams').element as HTMLInputElement).value).toBe('122.37')
    expect((wrapper.find('#taken_total_cash').element as HTMLInputElement).value).toBe('12237')
    await pickOption(wrapper, 'item_id', 'METAL')
    await wrapper.find('#source_amount_0').setValue('12237')
    expect(wrapper.find('[data-testid="pg-sources-total"]').text()).toBe('Sources total 12237.00 of Total Cash 12237.00')

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(purchaseGoldApi.create).toHaveBeenCalledWith(
      {
        type: 'HEAD',
        head_id: 28,
        customer_id: 29,
        item_id: 3,
        total_grams: 122.37,
        touch: 100,
        per_gram_cash: 100,
        purity: 122.37,
        total_cash: 12237,
        taken_total_cash: 12237,
        taken_total_grams: 122.37,
        taken_purity: 122.37,
        amnt_transfer_to_head: true,
        remarks: '',
        retailer_id: null,
        amount_sources: [{ source: 'CASH_ON_HAND', bank_id: null, amount: 12237 }],
      },
      [],
    )
  })

  it('takes a bank only on a Bank source, and hides the sources when the amount is not given', async () => {
    const wrapper = await mountPurchaseGold()
    expect(wrapper.find('#source_bank_0').attributes('disabled')).toBeDefined()
    await pickOption(wrapper, 'source_0', 'Bank')
    expect(wrapper.find('#source_bank_0').attributes('disabled')).toBeUndefined()

    await wrapper.find('[aria-label="Add source"]').trigger('click')
    expect(wrapper.findAll('[data-testid="pg-sources"] tbody tr')).toHaveLength(2)
    await wrapper.find('[aria-label="Remove source 2"]').trigger('click')
    expect(wrapper.findAll('[data-testid="pg-sources"] tbody tr')).toHaveLength(1)

    const toggle = wrapper.find('#amnt_transfer_to_head')
    expect(toggle.attributes('role')).toBe('switch')
    expect(toggle.attributes('aria-checked')).toBe('true')
    await toggle.trigger('click')
    // Found again: the test's Teleport stand-in re-creates the dialog's elements on a re-render
    // (the real Teleport keeps them).
    expect(wrapper.find('#amnt_transfer_to_head').attributes('aria-checked')).toBe('false')
    expect(wrapper.find('[data-testid="pg-sources"]').exists()).toBe(false)
  })
})

describe('Add Auto Entry dialog (legacy layout)', () => {
  async function mountAutoEntry() {
    const wrapper = track(
      mount(CashAutoEntryModal, {
        props: { headId: 28, headName: 'NIHAA(MITHUN)', cashUserId: 29, cashUserName: 'GOWTHAM' },
        global: { plugins: [createPinia()], stubs: { teleport: true } },
      }),
    )
    await flushPromises()
    return wrapper
  }

  it('reads "HEAD : head\'s cash" and previews the head\'s Total, whose cash the entry takes', async () => {
    const wrapper = await mountAutoEntry()
    expect(userDetailsApi.get).toHaveBeenCalledWith(28)
    expect(wrapper.find('[data-testid="ae-head"]').text()).toBe('NIHAA(MITHUN) : 4,013')
    const balance = wrapper.find('[data-testid="ae-balance"]')
    expect(balance.findAll('th').map((th) => th.text())).toEqual(['NIHAA(MITHUN)', 'Total'])
    const rowTexts = () =>
      wrapper.find('[data-testid="ae-balance"]').findAll('tbody tr').map((tr) => tr.findAll('td').map((td) => td.text()).join(' '))
    expect(rowTexts()).toEqual(['OB 4,013', 'Txn —', 'CB —'])

    await wrapper.find('#amount_0').setValue('500')
    expect(rowTexts()).toEqual(['OB 4,013', 'Txn −500', 'CB 3,513'])
  })

  it('adds every row into the change row as they are typed', async () => {
    const wrapper = await mountAutoEntry()
    await wrapper.find('#amount_0').setValue('100')
    await wrapper.find('[aria-label="Add a row after row 1"]').trigger('click')
    await wrapper.find('#amount_1').setValue('250.5')
    const change = wrapper.find('[data-testid="ae-balance-change"]')
    expect(change.findAll('td').map((td) => td.text())).toEqual(['Txn', '−350.5'])
    expect(change.findAll('td').at(1)!.classes()).toContain('text-red-600')
  })

  it('shows the change as rows are typed even when the head\'s balance is withheld', async () => {
    // A non-head gets no balance fields for the head (BalanceVisibility).
    vi.mocked(userDetailsApi.get).mockResolvedValue({ user: { user_id: 28 } } as never)
    const wrapper = await mountAutoEntry()
    const rowTexts = () =>
      wrapper.find('[data-testid="ae-balance"]').findAll('tbody tr').map((tr) => tr.findAll('td').map((td) => td.text()).join(' '))
    expect(rowTexts()).toEqual(['OB —', 'Txn —', 'CB —'])
    await wrapper.find('#amount_0').setValue('100')
    expect(rowTexts()).toEqual(['OB —', 'Txn −100', 'CB —'])
  })

  it('has a NEW EXPENSE line of Date-Time, Category, Amount, Remarks and Photos', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 11, 19, 0, 15, 19))
    const wrapper = await mountAutoEntry()
    expect(wrapper.text()).toContain('New Expense')
    const rows = wrapper.find('[data-testid="ae-rows"]')
    expect(rows.findAll('thead th').map((th) => th.text())).toEqual(['Date-Time', 'Category', 'Amount', 'Remarks', 'Remove or add a row'])
    expect((wrapper.find('#added_at_0').element as HTMLInputElement).value).toBe('19-12-2026 00:15')
    expect(labels(wrapper)).toContain('Photos')
    const footer = wrapper.findAll('form > div').at(-1)!
    expect(footer.findAll('button').map((b) => b.text())).toEqual(['Close', 'Save'])
  })

  it('adds a row under the one whose + was pressed, and removes rows', async () => {
    const wrapper = await mountAutoEntry()
    await wrapper.find('#amount_0').setValue('100')
    await wrapper.find('[aria-label="Add a row after row 1"]').trigger('click')
    await wrapper.find('#amount_1').setValue('200')
    await wrapper.find('[aria-label="Add a row after row 1"]').trigger('click')
    const amounts = () => wrapper.findAll('[data-testid="ae-rows"] tbody tr').map((tr) => (tr.find('input[type="number"]').element as HTMLInputElement).value)
    expect(amounts()).toEqual(['100', '', '200'])
    await wrapper.find('[aria-label="Remove row 2"]').trigger('click')
    expect(amounts()).toEqual(['100', '200'])
  })

  it('sends each row with its Date-Time as the backend date-time', async () => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 11, 19, 0, 15, 19))
    const wrapper = await mountAutoEntry()
    await wrapper.find('#amount_0').setValue('500')
    await wrapper.find('#remarks_0').setValue('tea')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(cashAutoEntryApi.create).toHaveBeenCalledWith(
      {
        type: 'AUTO_ENTRY',
        head_id: 28,
        cash_user_id: 29,
        transactions: [{ amount: 500, category_id: null, remarks: 'tea', added_at: '2026-12-19 00:15:00', images: [] }],
      },
      expect.any(Number),
    )
  })
})

describe('item grams hint', () => {
  it('reads the grams to 3 decimals, 0 for an item not held, nothing until loaded', () => {
    const map = new Map([[3, 122.37]])
    expect(itemGramsHint(map, 3)).toBe('122.370 g')
    expect(itemGramsHint(map, 9)).toBe('0.000 g')
    expect(itemGramsHint(null, 3)).toBeUndefined()
  })
})

describe('balance tables', () => {
  it('show "—" for a head whose balances are withheld instead of failing to draw', () => {
    // Non-heads get no balance fields for other users (BalanceVisibility).
    const table = mount(PartyBalanceCards, {
      props: { leftLabel: 'HEAD', leftObCash: undefined as never, leftObRtgs: undefined as never, leftCbCash: null, leftCbRtgs: null },
    })
    expect(table.findAll('tbody tr').at(0)!.findAll('td').map((td) => td.text())).toEqual(['OB', '—', '—', '—'])
  })

  it('name the cash columns as each dialog asks', () => {
    const props = { leftLabel: 'HEAD', leftObCash: 1, leftObRtgs: 2, leftCbCash: null, leftCbRtgs: null }
    const usual = mount(PartyBalanceCards, { props })
    expect(usual.findAll('th').map((th) => th.text())).toEqual(['HEAD', 'Hand Cash', 'RTGS Cash', 'Total'])
    const legacy = mount(PartyBalanceCards, { props: { ...props, cashLabel: 'Cash', rtgsLabel: 'RTGS' } })
    expect(legacy.findAll('th').map((th) => th.text())).toEqual(['HEAD', 'Cash', 'RTGS', 'Total'])
    expect(legacy.findAll('tbody tr').at(0)!.findAll('td').map((td) => td.text())).toEqual(['OB', '1', '2', '3'])
  })

  const cells = (w: ReturnType<typeof mount>, testId: string) =>
    w.find(`[data-testid="${testId}"]`).findAll('td').map((td) => td.text())

  it('show the change between OB and CB for each party, "—" until CB can be worked out', async () => {
    const props = {
      leftLabel: 'HEAD', leftObCash: 100000, leftObRtgs: 20000, leftCbCash: null as number | null, leftCbRtgs: null as number | null,
      rightLabel: 'USER', rightObCash: 0, rightObRtgs: 500, rightCbCash: null as number | null, rightCbRtgs: null as number | null,
    }
    const table = mount(PartyBalanceCards, { props })
    expect(table.findAll('tbody').at(0)!.findAll('tr').map((tr) => tr.find('td').text())).toEqual(['OB', 'Txn', 'CB'])
    expect(cells(table, 'balance-change-left')).toEqual(['Txn', '—', '—', '—'])

    // The parent's CB moves as the amount is typed; the row follows.
    await table.setProps({ leftCbCash: 95000, leftCbRtgs: 20000, rightCbCash: 5000, rightCbRtgs: 500 })
    expect(cells(table, 'balance-change-left')).toEqual(['Txn', '−5,000', '0', '−5,000'])
    expect(cells(table, 'balance-change-right')).toEqual(['Txn', '+5,000', '0', '+5,000'])
    const left = table.find('[data-testid="balance-change-left"]').findAll('td')
    expect(left.at(1)!.classes()).toContain('text-red-600')
    expect(left.at(2)!.classes()).toContain('text-slate-500')
    expect(table.find('[data-testid="balance-change-right"]').findAll('td').at(1)!.classes()).toContain('text-emerald-700')
  })

  it('show the gold change too, 0 for the measure a party is not kept in', () => {
    const table = mount(PartyBalanceCards, {
      props: {
        leftLabel: 'CUSTOMER', leftObCash: 0, leftObRtgs: 0, leftCbCash: 0, leftCbRtgs: 0,
        leftObGrams: 10, leftObPurity: 9.2, leftCbGrams: 12.5, leftCbPurity: 11.5,
        leftCategory: 'PURITY',
        rightLabel: 'HEAD', rightObCash: 1000, rightObRtgs: 0, rightCbCash: 1000, rightCbRtgs: 0,
        rightObGrams: 100.1, rightObPurity: 50.2, rightCbGrams: 97.6, rightCbPurity: 47.9,
      },
    })
    // PURITY customer: grams read 0 above and below, so they don't move.
    expect(cells(table, 'balance-change-left')).toEqual(['Txn', '0', '0', '0', '0', '+2.3'])
    // Float noise (50.2 − 47.9) is rounded away.
    expect(cells(table, 'balance-change-right')).toEqual(['Txn', '0', '0', '0', '−2.5', '−2.3'])
  })
})
