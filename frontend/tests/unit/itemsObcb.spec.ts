import { describe, expect, it, vi } from 'vitest'
import { customKeys, DEFAULT_PREFERENCE, toggleColumn, visibleColumns, type ColumnDef } from '@/lib/columnPrefs'
import {
  cellText,
  fetchAllItemsObcb,
  ITEMS_OBCB_COLUMNS,
  itemsObcbUserLabel,
  itemText,
  movesItem,
  numbered,
  obcbFigure,
  obcbTotals,
  PRINT_PAGE_SIZE,
  reportHeading,
  rowTone,
  startsGroup,
} from '@/lib/itemsObcb'
import type { ItemsObcbRow, UserDetailListItem } from '@/types'

// Values read off the live legacy screen (2026-12-22), read-only.
function row(over: Partial<ItemsObcbRow> = {}): ItemsObcbRow {
  return {
    stock_id: 5559,
    source: 'stock',
    given_by_name: 'HEAD',
    given_to_name: 'SAKTHI CHAINS',
    stock_type: 'OUT',
    entry_type: 'FITEM',
    type: 'NORMAL',
    item_name: 'FITEM',
    to_item_name: null,
    grams: 9.13,
    touch: 93,
    purity: 8.491,
    ob_grams: 9.13,
    cb_grams: 0,
    ob_purity: -47.773,
    cb_purity: -56.264,
    remarks: null,
    added_at: '2026-12-07 13:15:56',
    ...over,
  }
}

describe('Items OB & CB columns', () => {
  it('lists the legacy columns in the legacy order, Remarks hidden until switched on', () => {
    const shown = visibleColumns(ITEMS_OBCB_COLUMNS, DEFAULT_PREFERENCE).map((c) => c.label)
    expect(shown).toEqual([
      'Sno.', 'ID', 'Added At', 'Given By', 'Give To', 'Type', 'Entry Type', 'Item',
      'Grams', 'Touch', 'Purity', 'OB Grams', 'CB Grams', 'OB Purity', 'CB Purity',
    ])
    const withRemarks = toggleColumn(DEFAULT_PREFERENCE, 'remarks')
    expect(visibleColumns(ITEMS_OBCB_COLUMNS, withRemarks).map((c) => c.key).at(-1)).toBe('remarks')
  })
})

describe('startsHidden columns', () => {
  const columns: ColumnDef[] = [
    { key: 'id', label: 'ID', locked: true },
    { key: 'a', label: 'A' },
    { key: 'note', label: 'Note', startsHidden: true },
  ]

  it('is hidden by default and an untouched table stays "as it comes"', () => {
    expect(visibleColumns(columns, DEFAULT_PREFERENCE).map((c) => c.key)).toEqual(['id', 'a'])
    expect(customKeys(columns, DEFAULT_PREFERENCE)).toBeNull()
  })

  it('switching it on saves it in the list, and switching it off again removes it', () => {
    const on = toggleColumn(DEFAULT_PREFERENCE, 'note')
    expect(on.hidden).toEqual(['note'])
    expect(customKeys(columns, on)).toEqual(['id', 'a', 'note'])
    expect(toggleColumn(on, 'note').hidden).toEqual([])
  })

  it('leaves ordinary columns as before', () => {
    const off = toggleColumn(DEFAULT_PREFERENCE, 'a')
    expect(visibleColumns(columns, off).map((c) => c.key)).toEqual(['id'])
  })
})

describe('Items OB & CB rows', () => {
  it('shows "GOLD => METAL" (italic) for an entry with a second item, one item on conversions', () => {
    const lot = row({ item_name: 'METAL', to_item_name: 'GOLD', entry_type: 'METALS' })
    expect(movesItem(lot)).toBe(true)
    expect(itemText(lot)).toBe('METAL => GOLD')
    const change = row({ item_name: 'STONE', to_item_name: 'METAL', type: 'ITEMCHANGE' })
    expect(movesItem(change)).toBe(false)
    expect(itemText(change)).toBe('STONE')
    expect(itemText(row({ type: 'ITEMCONVERSION', item_name: 'GOLD', to_item_name: 'METAL' }))).toBe('GOLD')
    expect(itemText(row())).toBe('FITEM')
  })

  it('tints OUT and IN rows', () => {
    expect(rowTone(row())).toBe('out')
    expect(rowTone(row({ stock_type: 'IN' }))).toBe('in')
    expect(rowTone(row({ stock_type: '' }))).toBeNull()
  })

  it('starts a group at each new second', () => {
    const rows = [
      row({ added_at: '2026-12-07 11:55:28' }),
      row({ added_at: '2026-12-07 11:55:28' }),
      row({ added_at: '2026-12-05 16:48:26' }),
    ]
    expect([0, 1, 2].map((i) => startsGroup(rows, i))).toEqual([true, false, true])
  })

  it('adds up Grams and Purity exactly', () => {
    const rows = [row({ grams: 0.1, purity: 0.091 }), row({ grams: 0.2, purity: 0.029 }), row({ grams: 14.6, purity: 13.388 })]
    expect(obcbTotals(rows)).toEqual({ grams: 14.9, purity: 13.508 })
    expect(obcbTotals([])).toEqual({ grams: 0, purity: 0 })
  })

  it('prints figures with up to 4 decimals, no grouping', () => {
    expect(obcbFigure(13.388)).toBe('13.388')
    expect(obcbFigure('-43.53610')).toBe('-43.5361')
    expect(obcbFigure(1234.5)).toBe('1234.5')
    expect(obcbFigure(-0.00001)).toBe('0')
    expect(obcbFigure(null)).toBe('')
  })

  it('numbers the rows and gives print cells', () => {
    const [first] = numbered([row({ item_name: 'GOLD', to_item_name: 'GOLD' })])
    expect(first!.sno).toBe(1)
    expect(cellText(first!, 'item_name')).toBe('GOLD => GOLD')
    expect(cellText(first!, 'added_at')).toBe('07-Dec-2026 01:15 PM')
    expect(cellText(first!, 'cb_purity')).toBe('-56.264')
    expect(cellText(first!, 'given_to_name')).toBe('SAKTHI CHAINS')
  })
})

describe('Items OB & CB headings and labels', () => {
  it('reads "Report: NAME ==> ITEM Items OB & CB"', () => {
    expect(reportHeading('NIHAA(RAMESH)', null)).toBe('Report: NIHAA(RAMESH) Items OB & CB')
    expect(reportHeading('SAMEER', 'GOLD')).toBe('Report: SAMEER ==> GOLD Items OB & CB')
  })

  it('labels users with their role, phone and balances', () => {
    const user = {
      id: 1, name: 'SAMEER', full_name: 'SAMEER', type: 'EMPLOYEE', category_name: 'BOTH',
      phone_number: '9000000003', profile_img: null, is_active: true,
      gm: '69.7810', purity: '63.7050', last_txn_date: '2026-12-21',
    } as UserDetailListItem
    expect(itemsObcbUserLabel(user)).toBe('SAMEER(EMPLOYEE, 9000000003) ==> G = 69.781, P = 63.705, D = 21-Dec-2026')
    expect(itemsObcbUserLabel({ ...user, category_name: 'PURITY' } as UserDetailListItem)).toBe(
      'SAMEER(EMPLOYEE, 9000000003) ==> P = 63.705, D = 21-Dec-2026',
    )
    expect(itemsObcbUserLabel({ ...user, gm: undefined, purity: undefined } as UserDetailListItem)).toBe('SAMEER(EMPLOYEE, 9000000003)')
  })
})

describe('fetchAllItemsObcb', () => {
  it('collects every page for the print', async () => {
    const pageRows = (n: number) => Array.from({ length: n }, (_, i) => row({ stock_id: i }))
    const fetch = vi.fn()
      .mockResolvedValueOnce({ total_count: PRINT_PAGE_SIZE + 2, page_no: 1, page_size: PRINT_PAGE_SIZE, records: pageRows(PRINT_PAGE_SIZE) })
      .mockResolvedValueOnce({ total_count: PRINT_PAGE_SIZE + 2, page_no: 2, page_size: PRINT_PAGE_SIZE, records: pageRows(2) })
    const rows = await fetchAllItemsObcb(fetch, { item_id: 3 })
    expect(rows).toHaveLength(PRINT_PAGE_SIZE + 2)
    expect(fetch).toHaveBeenCalledTimes(2)
    expect(fetch.mock.calls[1]![0]).toEqual({ item_id: 3, page_size: PRINT_PAGE_SIZE, page_no: 2 })
  })
})
