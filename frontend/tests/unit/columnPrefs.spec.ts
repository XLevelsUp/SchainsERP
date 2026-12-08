import { describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { defineComponent, h } from 'vue'
import ColumnPicker from '@/components/ui/ColumnPicker.vue'
import DataTable from '@/components/ui/DataTable.vue'
import {
  arrangeFields,
  customKeys,
  DEFAULT_PREFERENCE,
  moveColumn,
  recordFields,
  toggleColumn,
  totalRow,
  visibleColumns,
  type ColumnDef,
  type ColumnPreference,
} from '@/lib/columnPrefs'
import { createColumnPrefsStore } from '@/lib/columnPrefsStore'
import type { ColumnPrefsApi } from '@/lib/columnPrefsApi'
import { itemsCsv } from '@/lib/items'
import { oneDayActionCsv } from '@/lib/oneDayAction'
import { balanceSheetCsv } from '@/lib/rolesHistory'
import { useTableColumns } from '@/lib/useTableColumns'
import { appSession } from '@/lib/authSession'
import type { BalanceSheet, Item, OneDayActionCashRow, OneDayActionStockRow } from '@/types'

// No router here: the composable then uses the app's realm.
vi.mock('vue-router', () => ({ useRoute: () => undefined }))

// Column show / hide / reorder in the listing tables (2026-12-08).

const columns: ColumnDef[] = [
  { key: 'sno', label: 'S.No.', pinned: 'start' },
  { key: 'name', label: 'Name', locked: true },
  { key: 'phone', label: 'Phone' },
  { key: 'role', label: 'Role' },
  { key: 'actions', label: '', pinned: 'end' },
]
const keys = (preference: ColumnPreference, defs = columns) => visibleColumns(defs, preference).map((c) => c.key)

describe('column rules', () => {
  it('shows every column until something is saved', () => {
    expect(keys(DEFAULT_PREFERENCE)).toEqual(['sno', 'name', 'phone', 'role', 'actions'])
    expect(customKeys(columns, DEFAULT_PREFERENCE)).toBeNull()
  })

  it('hides a column, but never a locked or pinned one', () => {
    const preference = { hidden: ['phone', 'name', 'sno', 'actions'], order: [] }
    expect(keys(preference)).toEqual(['sno', 'name', 'role', 'actions'])
    expect(toggleColumn(toggleColumn(DEFAULT_PREFERENCE, 'phone'), 'phone').hidden).toEqual([])
  })

  it('moves columns between the pinned ones only', () => {
    const moved = moveColumn(columns, DEFAULT_PREFERENCE, 'role', -1)
    expect(keys(moved)).toEqual(['sno', 'name', 'role', 'phone', 'actions'])
    expect(moveColumn(columns, DEFAULT_PREFERENCE, 'name', -1)).toBe(DEFAULT_PREFERENCE)
    expect(moveColumn(columns, DEFAULT_PREFERENCE, 'role', 1)).toBe(DEFAULT_PREFERENCE)
    expect(moveColumn(columns, DEFAULT_PREFERENCE, 'actions', -1)).toBe(DEFAULT_PREFERENCE)
  })

  it('puts a column added to the screen later beside the one it follows', () => {
    const preference = { hidden: [], order: ['role', 'name'] }
    // "phone" isn't in the save: it follows "name", as in the code.
    expect(keys(preference)).toEqual(['sno', 'role', 'name', 'phone', 'actions'])
  })

  it('keeps the place of a column the screen is not offering right now', () => {
    const preference = { hidden: [], order: ['phone', 'percent', 'name', 'role'] }
    const moved = moveColumn(columns, preference, 'role', -1)
    expect(moved.order).toContain('percent')
    expect(keys(moved)).toEqual(['sno', 'phone', 'role', 'name', 'actions'])
  })

  it('merges the cells before the first total into the Total label', () => {
    expect(totalRow(columns.slice(0, 4), ['role'])).toEqual([
      { key: '', span: 3, label: true },
      { key: 'role', span: 1, label: false },
    ])
    expect(totalRow([columns[3]!, columns[1]!], ['role'])).toEqual([
      { key: 'role', span: 1, label: true },
      { key: 'name', span: 1, label: false },
    ])
  })
})

describe('exports follow the columns', () => {
  const fields = [{ col: 'a' }, { col: 'b' }, { col: 'b' }, { col: '' }]

  it('is the full file while the table is untouched', () => {
    expect(arrangeFields(fields, null)).toBe(fields)
    expect(recordFields(null)).toBeUndefined()
  })

  it('takes the shown columns, in order, once customised', () => {
    expect(arrangeFields(fields, ['b', 'a'])).toEqual([{ col: 'b' }, { col: 'b' }, { col: 'a' }])
    expect(recordFields(['b', 'a'], { b: ['b1', 'b2'] })).toBe('b1,b2,a')
  })

  it('writes the items file with the chosen columns', () => {
    const item = { item_name: 'GOLD', order_no: 1, item_touch: 92, is_need_fitem_shown: false, is_active: true } as unknown as Item
    expect(itemsCsv([item], ['item_name', 'order_no'])).toBe('Item Name,Orders No\r\nGOLD,1')
  })

  it('gives One Day Action a header per section once a table is customised', () => {
    const stock = { id: 1, grams: '5', purity: '4' } as unknown as OneDayActionStockRow
    const cash = { id: 2, amount: '100', type: 'EXPENSE' } as unknown as OneDayActionCashRow
    expect(oneDayActionCsv([stock], [cash], { stock: ['id', 'grams'], cash: ['amount', 'id'] }).split('\n')).toEqual([
      '"Section","ID","Grams"',
      '"STOCK","1","5"',
      '"Section","Amount","ID"',
      '"CASH","100","2"',
    ])
  })

  it('writes a balance sheet with the chosen columns and their totals', () => {
    const side = { count: 0, rows: [], grams: '1', purity: '2' }
    const sheet = {
      out: { ...side, rows: [{ name: 'A', grams: '1', purity: '2', last_txn_date: null }] },
      in: side,
      total: side,
    } as unknown as BalanceSheet
    expect(balanceSheetCsv(sheet, {}, ['sno', 'name', 'purity']).split('\n')).toEqual([
      '"Side","S.No.","Name","Purity"',
      '"OUT","1","A","2"',
      '"OUT TOTAL","","","2"',
      '"IN TOTAL","","","2"',
      '"TOTAL","","","2"',
    ])
  })
})

function fakeApi(saved: Record<string, ColumnPreference> = {}) {
  return {
    list: vi.fn(async () => saved),
    save: vi.fn(async (_: string, preference: ColumnPreference) => preference),
    reset: vi.fn(async () => ({ success: true, message: '', data: null })),
  } satisfies ColumnPrefsApi
}

describe('saved setups', () => {
  it('loads once per account and again for another account', async () => {
    const api = fakeApi({ users: { hidden: ['role'], order: [] } })
    let token: string | null = 'one'
    const store = createColumnPrefsStore(api, () => token)

    await store.load()
    await store.load()
    expect(api.list).toHaveBeenCalledTimes(1)
    expect(store.get('users')?.hidden).toEqual(['role'])

    token = 'two'
    expect(store.get('users')).toBeUndefined()
    await store.load()
    expect(api.list).toHaveBeenCalledTimes(2)
  })

  it('keeps a change made while the load was still on its way', async () => {
    const api = fakeApi({ users: { hidden: ['role'], order: [] } })
    const store = createColumnPrefsStore(api, () => 'one')
    const loading = store.load()
    const saving = store.save('users', { hidden: ['phone'], order: [] })
    await Promise.all([loading, saving])
    expect(store.get('users')?.hidden).toEqual(['phone'])
  })

  it('keeps the choice on screen when saving fails, and says so', async () => {
    const api = fakeApi()
    api.save.mockRejectedValueOnce(new Error('offline'))
    const store = createColumnPrefsStore(api, () => 'one')
    await store.save('users', { hidden: ['role'], order: [] })
    expect(store.get('users')?.hidden).toEqual(['role'])
    expect(store.error()).toContain("Couldn't save")
  })
})

describe('the Columns button with a table', () => {
  it('hides, reorders and resets, saving to the account', async () => {
    appSession.save({ token: 'spec-token', user: { user_id: 1 } as never })
    const requests: { method: string; url: string; body: string | undefined }[] = []
    vi.stubGlobal('fetch', async (url: string, init: RequestInit) => {
      requests.push({ method: init.method!, url, body: init.body as string | undefined })
      return new Response(JSON.stringify({ success: true, data: {} }), { status: 200 })
    })

    const page = mount(
      defineComponent(() => {
        const table = useTableColumns('spec-table', [
          { key: 'name' as const, label: 'Name', locked: true },
          { key: 'phone' as const, label: 'Phone' },
          { key: 'role' as const, label: 'Role' },
        ])
        return () =>
          h('div', [
            h(ColumnPicker, { table }),
            h(DataTable as never, { columns: table.columns, rows: [{ name: 'A', phone: '1', role: 'HEAD' }] }),
          ])
      }),
      { global: { plugins: [createPinia()] } },
    )
    const headers = () => page.findAll('th').map((th) => th.text())
    await flushPromises()
    expect(headers()).toEqual(['Name', 'Phone', 'Role'])

    await page.find('button[aria-haspopup]').trigger('click')
    const boxes = page.findAll('input[type="checkbox"]')
    expect(boxes[0]!.attributes('disabled')).toBeDefined()

    await boxes[1]!.trigger('change')
    expect(headers()).toEqual(['Name', 'Role'])

    await page.find('button[aria-label="Move Role earlier"]').trigger('click')
    // One step in the picker's list: past the hidden Phone, then past Name.
    expect(headers()).toEqual(['Name', 'Role'])
    await page.find('button[aria-label="Move Role earlier"]').trigger('click')
    expect(headers()).toEqual(['Role', 'Name'])
    await flushPromises()
    const last = requests.at(-1)!
    expect(last.method).toBe('PUT')
    expect(last.url).toContain('/column-preferences/spec-table')
    expect(JSON.parse(last.body!)).toEqual({ hidden: ['phone'], order: ['role', 'name', 'phone'] })

    await page.findAll('button').find((b) => b.text() === 'Reset to default')!.trigger('click')
    expect(headers()).toEqual(['Name', 'Phone', 'Role'])
    await flushPromises()
    expect(requests.at(-1)!.method).toBe('DELETE')

    appSession.clear()
    vi.unstubAllGlobals()
  })
})
