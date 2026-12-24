import { describe, expect, it, vi } from 'vitest'
import type { Item } from '@/types'

// "Opens Lot Picker" (2026-12-23): every item from the API says whether it
// opens the lot picker; the metal_popup_items setting is only the fallback.

vi.mock('@/lib/systemSettingsApi', () => ({
  systemSettingsApi: { get: vi.fn(() => Promise.resolve({ setting_value: [1] })) },
}))

const { isMetalItem, loadMetalItemIds } = await import('@/lib/metalItem')
const { itemsCsv } = await import('@/lib/items')

function item(over: Partial<Item>): Item {
  return {
    item_id: 1, item_name: 'Metal', is_active: true, default_touch: 92, item_touch: 0, added_at: '',
    is_need_fitem_shown: false, mtouch: null, is_barcode: false, is_no_barcode: false, order_no: 1, ...over,
  }
}

describe('lot picker items', () => {
  it("follows the item's own flag over the setting", async () => {
    await loadMetalItemIds()
    expect(isMetalItem(item({ item_id: 10, item_name: 'FITEM', opens_lot_picker: true }))).toBe(true)
    expect(isMetalItem(item({ item_id: 1, opens_lot_picker: false }))).toBe(false)
  })

  it('falls back to the setting for an item without the flag', async () => {
    await loadMetalItemIds()
    expect(isMetalItem(item({ item_id: 1 }))).toBe(true)
    expect(isMetalItem(item({ item_id: 10, item_name: 'FITEM' }))).toBe(false)
    expect(isMetalItem(undefined)).toBe(false)
  })

  it('exports the column', () => {
    const csv = itemsCsv([item({ item_name: 'FITEM', opens_lot_picker: true })], ['item_name', 'opens_lot_picker'])
    expect(csv).toBe('Item Name,Opens Lot Picker\r\nFITEM,Yes')
  })
})
