import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import CashTxnEntryModal from '@/components/cash-txn/CashTxnEntryModal.vue'
import GoldToCashModal from '@/components/cash-txn/GoldToCashModal.vue'
import AmountSourcesTable from '@/components/cash-txn/AmountSourcesTable.vue'
import BaseFileInput from '@/components/ui/BaseFileInput.vue'
import CameraCapture from '@/components/ui/CameraCapture.vue'
import { cashTxnDetailsApi, toCashTxnPayload } from '@/lib/cashTxnDetailsApi'
import { goldToCashApi } from '@/lib/goldToCashApi'
import { userDetailsApi } from '@/lib/userDetailsApi'
import { cashCategoriesApi } from '@/lib/cashCategoriesApi'
import { balanceAfter } from '@/lib/cashPay'
import { cameraErrorMessage, fitWithin, photoFileName } from '@/lib/camera'
import { amountSourcesMatch, amountSourcesTotal, emptyAmountSource, withSource } from '@/lib/amountSources'
import { cashMethodLabel } from '@/lib/cashTxnTypes'
import type { CashTxnPostFormValues } from '@/types'

// Cash Management's Pay and Gold To Cash dialogs, laid out as the legacy
// "Add Expense" and "Add Gold To Cash" (2026-12-19).

vi.mock('@/lib/cashTxnDetailsApi', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/lib/cashTxnDetailsApi')>()
  return { ...actual, cashTxnDetailsApi: { postIncome: vi.fn(), postExpense: vi.fn() } }
})
vi.mock('@/lib/goldToCashApi', () => ({ goldToCashApi: { create: vi.fn(), correct: vi.fn() } }))
vi.mock('@/lib/userDetailsApi', () => ({ userDetailsApi: { get: vi.fn() } }))
vi.mock('@/lib/cashCategoriesApi', () => ({ cashCategoriesApi: { list: vi.fn() } }))

const HEAD = { user_id: 28, rak_cash_balance: 4013, rak_rtgs_balance: 0, grams_grand_total: 156.245, purity_grand_total: 1005.46, category_name: 'BOTH' }
const CUSTOMER = { user_id: 29, rak_cash_balance: 0, rak_rtgs_balance: 0, grams_grand_total: -70.551, purity_grand_total: -78.68, category_name: 'BOTH' }
const banks = [{ bank_id: 5, account_name: 'SBI CURRENT' }]

const mounted: VueWrapper[] = []
function track<T extends VueWrapper>(wrapper: T): T {
  mounted.push(wrapper)
  return wrapper
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(userDetailsApi.get).mockImplementation(async (id: number) => ({ user: id === 28 ? HEAD : CUSTOMER }) as never)
  vi.mocked(cashCategoriesApi.list).mockResolvedValue([])
  vi.mocked(cashTxnDetailsApi.postExpense).mockResolvedValue({} as never)
  vi.mocked(cashTxnDetailsApi.postIncome).mockResolvedValue({} as never)
  vi.mocked(goldToCashApi.create).mockResolvedValue({} as never)
})

afterEach(() => {
  mounted.splice(0).forEach((w) => w.unmount())
  vi.clearAllMocks()
  vi.unstubAllGlobals()
})

// Label texts in document order, without the required "*".
function labels(wrapper: VueWrapper): string[] {
  return wrapper
    .findAll('label')
    .filter((l) => !l.classes().includes('sr-only'))
    .map((l) => l.text().replace(/\s*\*$/, '').trim())
}

function fieldLabels(wrapper: VueWrapper): string[] {
  // Field labels only: the drop zone and the Browse button are labels too.
  return labels(wrapper).filter((t) => !t.startsWith('Drag & drop') && !t.startsWith('Browse'))
}

async function mountEntry(direction: 'in' | 'out') {
  const wrapper = track(
    mount(CashTxnEntryModal, {
      props: { headId: 28, headName: 'NIHAA(MITHUN)', userId: 29, userName: 'GOWTHAM', direction, banks: banks as never },
      global: { plugins: [createPinia()], stubs: { teleport: true } },
    }),
  )
  await flushPromises()
  return wrapper
}

async function mountGoldToCash() {
  const wrapper = track(
    mount(GoldToCashModal, {
      props: { headId: 28, headName: 'NIHAA(MITHUN)', customerId: 29, customerName: 'GOWTHAM', banks: banks as never },
      global: { plugins: [createPinia()], stubs: { teleport: true } },
    }),
  )
  await flushPromises()
  return wrapper
}

function sentForm(): CashTxnPostFormValues {
  return vi.mocked(cashTxnDetailsApi.postExpense).mock.calls[0]![0]
}

describe('Pay dialog (legacy "Add Expense")', () => {
  it('reads "HEAD to USER :" over Hand Cash / RTGS Cash / Total tables', async () => {
    const wrapper = await mountEntry('out')
    expect(wrapper.find('h2').text()).toBe('Add Expense')
    expect(wrapper.find('[data-testid="pay-parties"]').text()).toBe('NIHAA(MITHUN) to GOWTHAM :')
    const headers = wrapper.findAll('th').map((th) => th.text())
    expect(headers.slice(0, 4)).toEqual(['NIHAA(MITHUN)', 'Hand Cash', 'RTGS Cash', 'Total'])
    expect(headers).toContain('GOWTHAM')
  })

  it('has the legacy fields in the legacy order, Close left and Save right', async () => {
    const wrapper = await mountEntry('out')
    expect(fieldLabels(wrapper)).toEqual([
      'Category',
      'Amount',
      'Source Type',
      'Amount Transfer From Head',
      'Remarks',
      'Photos',
      'Remainder At',
      'Remainder',
    ])
    expect(wrapper.find('#category_id').text()).toContain('Choose Category')
    expect(wrapper.find('[role="switch"]').attributes('aria-checked')).toBe('true')
    expect(wrapper.text()).toContain('Drag & drop files here …')
    expect(wrapper.find('[data-testid="file-input-selected"]').text()).toBe('Select files…')
    expect(wrapper.findAll('button').some((b) => b.text() === 'Take Photo')).toBe(true)
    const footer = wrapper.findAll('form > div').at(-1)!
    expect(footer.findAll('button').map((b) => b.text())).toEqual(['Close', 'Save'])
  })

  it('moves the balances on Yes, as before', async () => {
    const wrapper = await mountEntry('out')
    await wrapper.find('#amount').setValue('500')
    const cells = wrapper.findAll('tbody tr').map((tr) => tr.findAll('td').map((td) => td.text()))
    // Head CB: 4013 − 500 = 3513; user CB: 0 + 500. The change row shows the sum.
    expect(cells[1]).toEqual(['Txn', '−500', '0', '−500'])
    expect(cells[2]).toEqual(['CB', '3,513', '0', '3,513'])
    expect(cells[4]).toEqual(['Txn', '+500', '0', '+500'])
    expect(cells[5]).toEqual(['CB', '500', '0', '500'])

    await wrapper.find('form').trigger('submit')
    await flushPromises()
    const form = sentForm()
    expect(form.amnt_transfer_from_head).toBe(true)
    expect(form.amount).toBe(500)
  })

  it('No hides Source Type, keeps CB = OB, and sends it as record only', async () => {
    const wrapper = await mountEntry('out')
    await wrapper.find('#amount').setValue('500')
    await wrapper.find('[role="switch"]').trigger('click')

    expect(wrapper.find('#payment_method').exists()).toBe(false)
    expect(fieldLabels(wrapper)).not.toContain('Source Type')
    expect(wrapper.find('[data-testid="pay-record-only"]').exists()).toBe(true)
    const cells = wrapper.findAll('tbody tr').map((tr) => tr.findAll('td').map((td) => td.text()))
    // Record only: nothing moves, so the change row reads 0.
    expect(cells[1]).toEqual(['Txn', '0', '0', '0'])
    expect(cells[2]).toEqual(['CB', '4,013', '0', '4,013'])
    expect(cells[4]).toEqual(['Txn', '0', '0', '0'])
    expect(cells[5]).toEqual(['CB', '0', '0', '0'])

    await wrapper.find('form').trigger('submit')
    await flushPromises()
    const payload = toCashTxnPayload(sentForm())
    expect(payload.amnt_transfer_from_head).toBe(false)
    expect(payload.payment_method).toBe('CASH_ON_HAND')
    expect(payload.bank_account_id).toBeNull()
  })

  it('sends Remainder and Remainder At, and clears the date with its X', async () => {
    const wrapper = await mountEntry('out')
    await wrapper.find('#amount').setValue('500')
    await wrapper.find('#remainder').setValue('Collect the bill')
    const date = wrapper.find('#remainder_at')
    await date.setValue('25-12-2026')
    await date.trigger('blur')
    expect(wrapper.find('[aria-label="Clear Remainder At"]').exists()).toBe(true)

    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(sentForm().remainder).toBe('Collect the bill')
    expect(sentForm().remainder_at).toBe('2026-12-25')

    await wrapper.find('[aria-label="Clear Remainder At"]').trigger('click')
    expect((wrapper.find('#remainder_at').element as HTMLInputElement).value).toBe('')
  })

  it('opens the camera panel under Take Photo', async () => {
    vi.stubGlobal('isSecureContext', false)
    const wrapper = await mountEntry('out')
    const take = wrapper.findAll('button').find((b) => b.text() === 'Take Photo')!
    await take.trigger('click')
    await flushPromises()
    expect(wrapper.findComponent(CameraCapture).exists()).toBe(true)
    expect(wrapper.text()).toContain('The camera needs a secure (https) page')
    await take.trigger('click')
    expect(wrapper.findComponent(CameraCapture).exists()).toBe(false)
  })

  it('leaves Receive as it was: no switch, no reminder fields, same request', async () => {
    const wrapper = await mountEntry('in')
    expect(wrapper.find('h2').text()).toBe('Add Income (Receive)')
    expect(wrapper.find('[role="switch"]').exists()).toBe(false)
    expect(wrapper.find('#remainder').exists()).toBe(false)
    await wrapper.find('#amount').setValue('100')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    const form = vi.mocked(cashTxnDetailsApi.postIncome).mock.calls[0]![0]
    const payload = toCashTxnPayload(form)
    expect(Object.keys(payload).sort()).toEqual(
      ['amount', 'bank_account_id', 'category_id', 'images', 'payment_method', 'recipient_id', 'remarks', 'sender_id'],
    )
  })
})

describe('Gold To Cash dialog (legacy "Add Gold To Cash")', () => {
  it('reads "CUSTOMER to HEAD :", customer table first, with Cash / RTGS', async () => {
    const wrapper = await mountGoldToCash()
    expect(wrapper.find('h2').text()).toBe('Add Gold To Cash')
    expect(wrapper.text()).toContain('( Head given cash for return GOLD )')
    expect(wrapper.find('[data-testid="g2c-parties"]').text()).toBe('GOWTHAM to NIHAA(MITHUN) :')
    const headers = wrapper.findAll('th').map((th) => th.text())
    expect(headers.slice(0, 6)).toEqual(['GOWTHAM', 'Cash', 'RTGS', 'Total', 'Grams', 'Purity'])
    expect(headers.slice(6, 12)).toEqual(['NIHAA(MITHUN)', 'Cash', 'RTGS', 'Total', 'Grams', 'Purity'])
  })

  it('has the legacy fields in the legacy order, no photos, Close left and Save right', async () => {
    const wrapper = await mountGoldToCash()
    expect(labels(wrapper)).toEqual(['Total Gold', 'Touch', 'Purity', 'Per Gram Purity Rate', 'Total Cash', 'Remarks'])
    expect((wrapper.find('#touch').element as HTMLInputElement).value).toBe('100')
    expect(wrapper.find('input[type="file"]').exists()).toBe(false)
    expect(wrapper.find('h3').text()).toBe('Amount Sources')
    expect(wrapper.find('[data-testid="amount-sources"] thead').text()).toContain('S.No.')
    const footer = wrapper.findAll('form > div').at(-1)!
    expect(footer.findAll('button').map((b) => b.text())).toEqual(['Close', 'Save'])
  })

  it('works out purity and cash, and sends the same fields as before', async () => {
    const wrapper = await mountGoldToCash()
    await wrapper.find('#total_grams').setValue('10')
    await wrapper.find('#touch').setValue('91.6')
    await wrapper.find('#per_gram_cash').setValue('7000')
    expect((wrapper.find('#total_gold').element as HTMLInputElement).value).toBe('9.16')
    expect((wrapper.find('#total_cash').element as HTMLInputElement).value).toBe('64120')
    await wrapper.find('#source_amount_0').setValue('64120')
    await wrapper.find('form').trigger('submit')
    await flushPromises()
    expect(goldToCashApi.create).toHaveBeenCalledWith({
      head_id: 28,
      customer_id: 29,
      total_gold: 9.16,
      touch: 91.6,
      total_grams: 10,
      per_gram_cash: 7000,
      total_cash: 64120,
      remarks: '',
      retailer_id: null,
      amount_sources: [{ source: 'CASH_ON_HAND', bank_id: null, amount: 64120 }],
    })
  })

  // As the legacy books it (2026-12-28): cash off the head, gold onto the
  // customer; the head's gold and the customer's cash don't move.
  it('previews what is saved: the customer gains gold, the head only pays cash', async () => {
    const wrapper = await mountGoldToCash()
    await wrapper.find('#total_grams').setValue('10')
    await wrapper.find('#touch').setValue('91.6')
    await wrapper.find('#per_gram_cash').setValue('1000')
    await wrapper.find('#source_amount_0').setValue('9160')
    const change = wrapper.findAll('tr').map((tr) => tr.findAll('th,td').map((c) => c.text())).filter((r) => r[0] === 'Txn')
    expect(change).toEqual([
      ['Txn', '0', '0', '0', '+10', '+9.16'],
      ['Txn', '−9,160', '0', '−9,160', '0', '0'],
    ])
  })
})

describe('Amount Sources table', () => {
  it('adds and removes rows; the last row can\'t be removed; only a Bank row takes a bank', async () => {
    let rows = [emptyAmountSource()]
    const wrapper = track(
      mount(AmountSourcesTable, {
        props: {
          modelValue: rows,
          'onUpdate:modelValue': async (v: typeof rows) => {
            rows = v
            await wrapper.setProps({ modelValue: v })
          },
          bankOptions: [{ value: 5, label: 'SBI CURRENT' }],
          totalCash: 100,
        },
        global: { plugins: [createPinia()], stubs: { teleport: true } },
      }),
    )
    expect(wrapper.find('[aria-label="Remove source 1"]').attributes('disabled')).toBeDefined()
    await wrapper.find('[aria-label="Add source"]').trigger('click')
    expect(rows).toHaveLength(2)
    expect(wrapper.findAll('tbody tr')).toHaveLength(2)
    await wrapper.find('[aria-label="Remove source 2"]').trigger('click')
    expect(rows).toHaveLength(1)
    // The bank only opens for a Bank row.
    expect(wrapper.find('#source_bank_0').attributes('disabled')).toBeDefined()
    await wrapper.find('#source_0').trigger('click')
    await wrapper.findAll('[role="option"]').find((o) => o.text().includes('Bank'))!.trigger('click')
    expect(rows[0]!.source).toBe('BANK')
    expect(wrapper.find('#source_bank_0').attributes('disabled')).toBeUndefined()
  })
})

describe('Browse bar on the file input', () => {
  it('says how many files are picked', async () => {
    const file = new File(['x'], 'a.jpg', { type: 'image/jpeg' })
    const wrapper = track(mount(BaseFileInput, { props: { id: 'p', modelValue: [], browseBar: true, dropText: 'Drop here' } }))
    expect(wrapper.text()).toContain('Drop here')
    expect(wrapper.find('[data-testid="file-input-selected"]').text()).toBe('Select files…')
    expect(wrapper.findAll('label[for="p"]').map((l) => l.text())).toContain('Browse …')
    await wrapper.setProps({ modelValue: [file, file] })
    expect(wrapper.find('[data-testid="file-input-selected"]').text()).toBe('2 files selected')
  })

  it('stays as before without it', () => {
    const wrapper = track(mount(BaseFileInput, { props: { id: 'p', modelValue: [] } }))
    expect(wrapper.find('[data-testid="file-input-selected"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('Add receipt images, or drag and drop')
  })
})

describe('Take Photo camera', () => {
  it('explains a refused or missing camera', () => {
    expect(cameraErrorMessage({ name: 'NotAllowedError' })).toMatch(/refused/)
    expect(cameraErrorMessage({ name: 'NotFoundError' })).toMatch(/No camera/)
    expect(cameraErrorMessage({ name: 'NotReadableError' })).toMatch(/in use/)
    expect(cameraErrorMessage(new Error('x'))).toMatch(/could not be started/)
    expect(cameraErrorMessage(null, false)).toMatch(/secure \(https\)/)
  })

  it('shrinks a large frame and names the photo by the time', () => {
    expect(fitWithin(3200, 1800)).toEqual({ width: 1600, height: 900 })
    expect(fitWithin(1280, 720)).toEqual({ width: 1280, height: 720 })
    expect(photoFileName(new Date(2026, 11, 19, 14, 30, 5))).toBe('photo-20261219-143005.jpg')
  })

  it('switches the camera off when the panel closes', async () => {
    const stop = vi.fn()
    const stream = { getTracks: () => [{ stop }] }
    vi.stubGlobal('isSecureContext', true)
    vi.stubGlobal('navigator', { mediaDevices: { getUserMedia: vi.fn().mockResolvedValue(stream) } })
    const wrapper = mount(CameraCapture)
    await flushPromises()
    wrapper.unmount()
    expect(stop).toHaveBeenCalled()
  })

  it('shows why the camera did not start', async () => {
    vi.stubGlobal('isSecureContext', true)
    vi.stubGlobal('navigator', {
      mediaDevices: { getUserMedia: vi.fn().mockRejectedValue({ name: 'NotAllowedError' }) },
    })
    const wrapper = track(mount(CameraCapture))
    await flushPromises()
    expect(wrapper.find('[role="alert"]').text()).toMatch(/Camera access was refused/)
  })
})

describe('Pay maths and payload', () => {
  it('moves cash or RTGS, or nothing when the amount is only recorded', () => {
    const ob = { cash: 4013, rtgs: 10 }
    expect(balanceAfter(ob, null, 'CASH_ON_HAND', -1)).toBeNull()
    expect(balanceAfter(ob, 500, 'CASH_ON_HAND', -1)).toEqual({ cash: 3513, rtgs: 10 })
    expect(balanceAfter(ob, 500, 'BANK', 1)).toEqual({ cash: 4013, rtgs: 510 })
    expect(balanceAfter(ob, 500, 'BANK', -1, false)).toEqual({ cash: 4013, rtgs: 10 })
  })

  it('sends the switch and reminders only when set', () => {
    const base: CashTxnPostFormValues = {
      sender_id: 28,
      recipient_id: 29,
      category_id: null,
      amount: 500,
      payment_method: 'BANK',
      bank_account_id: 5,
      remarks: '',
      images: [],
    }
    expect(toCashTxnPayload(base)).not.toHaveProperty('amnt_transfer_from_head')
    expect(toCashTxnPayload({ ...base, remainder: '  ', remainder_at: '' })).not.toHaveProperty('remainder')
    expect(toCashTxnPayload({ ...base, amnt_transfer_from_head: true })).toMatchObject({
      amnt_transfer_from_head: true,
      payment_method: 'BANK',
      bank_account_id: 5,
    })
    expect(toCashTxnPayload({ ...base, amnt_transfer_from_head: false, remainder: ' Bill ', remainder_at: '2026-12-25' })).toMatchObject({
      amnt_transfer_from_head: false,
      payment_method: 'CASH_ON_HAND',
      bank_account_id: null,
      remainder: 'Bill',
      remainder_at: '2026-12-25',
    })
  })

  it('labels a record-only entry in the history', () => {
    expect(cashMethodLabel('CASH_ON_HAND', null, false)).toBe('Recorded only')
    expect(cashMethodLabel('CASH_ON_HAND', null, true)).toBe('Cash on hand')
    expect(cashMethodLabel('BANK', 'SBI')).toBe('SBI')
  })

  it('adds up the sources and drops a bank on cash', () => {
    const rows = [
      { source: 'CASH_ON_HAND' as const, bank_id: null, amount: 60 },
      { source: 'BANK' as const, bank_id: 5, amount: 40 },
    ]
    expect(amountSourcesTotal(rows)).toBe(100)
    expect(amountSourcesMatch(rows, 100)).toBe(true)
    expect(amountSourcesMatch(rows, 100.01)).toBe(false)
    expect(withSource(rows[1]!, 'CASH_ON_HAND')).toEqual({ source: 'CASH_ON_HAND', bank_id: null, amount: 40 })
    expect(withSource(rows[0]!, 'BANK').bank_id).toBeNull()
  })
})
