import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import {
  createAppDashboardApi,
  createConsoleDashboardApi,
  dueReminderCount,
  entriesLabel,
  formatCash,
  formatGrams,
  reminderDue,
  sortReminders,
} from '@/lib/dashboard'
import TodayTiles from '@/components/dashboard/TodayTiles.vue'
import ActivityFeed from '@/components/dashboard/ActivityFeed.vue'
import ItemBalanceCard from '@/components/dashboard/ItemBalanceCard.vue'
import type { DashboardToday, Reminder } from '@/types'

// The Dashboard (2026-12-16): the first menu item in both logins.

const note = (id: number, remainder_at: string | null, is_completed = false, extra: Partial<Reminder> = {}): Reminder => ({
  id,
  description: `note ${id}`,
  is_completed,
  is_viewed: false,
  added_by: 5,
  added_by_name: 'Me',
  assign_to: 5,
  assign_to_name: 'Me',
  remainder_at,
  created_at: '2026-12-16 10:00:00',
  ...extra,
})

const today: DashboardToday = {
  date: '2026-12-16',
  stock: {
    entries: 3,
    grams: 150.5,
    purity: 120.25,
    in: { entries: 1, grams: 100, purity: 92 },
    out: { entries: 2, grams: 50.5, purity: 28.25 },
  },
  cash: { entries: 2, in: { entries: 1, amount: 125000 }, out: { entries: 1, amount: 2500.5 } },
}

describe('dashboard figures', () => {
  it('shows weights to 3 decimals and rupees with Indian grouping', () => {
    expect(formatGrams(1234.5678)).toBe('1,234.568')
    expect(formatGrams(0)).toBe('0')
    expect(formatGrams(null)).toBe('—')
    expect(formatCash(125000)).toBe('₹1,25,000.00')
    expect(formatCash(-2500.5)).toBe('−₹2,500.50')
    expect(formatCash(undefined)).toBe('—')
    expect(entriesLabel(1)).toBe('1 entry')
    expect(entriesLabel(0)).toBe('0 entries')
  })

  it('loads the app dashboard and sends the special password with the console one', async () => {
    const client = { get: vi.fn().mockResolvedValue({ success: true, message: '', data: { date: '2026-12-16' } }) }
    await expect(createAppDashboardApi(client as never).get()).resolves.toEqual({ date: '2026-12-16' })
    expect(client.get).toHaveBeenLastCalledWith('/dashboard')

    await createConsoleDashboardApi(client as never).get('secret')
    expect(client.get).toHaveBeenLastCalledWith('/dashboard', { 'X-Special-Password': 'secret' })
  })
})

describe('reminders', () => {
  it('reads the envelope and deletes with the login password', async () => {
    const client = {
      get: vi.fn().mockResolvedValue({ success: true, message: '', data: [note(1, null)] }),
      delete: vi.fn().mockResolvedValue({ success: true, message: '', data: null }),
    }
    // The real module: the panel's tests below replace it.
    const { createRemindersApi } = await vi.importActual<typeof import('@/lib/remindersApi')>('@/lib/remindersApi')
    const reminders = createRemindersApi(client as never)
    await expect(reminders.list()).resolves.toEqual([note(1, null)])
    await reminders.remove(7, 'pass')
    expect(client.delete).toHaveBeenCalledWith('/reminders/7', { current_password: 'pass' })
  })

  it('knows overdue, due today, upcoming, undated and done', () => {
    const on = '2026-12-16'
    expect(reminderDue(note(1, '2026-12-15'), on)).toBe('overdue')
    expect(reminderDue(note(1, '2026-12-16'), on)).toBe('today')
    expect(reminderDue(note(1, '2026-12-17'), on)).toBe('upcoming')
    expect(reminderDue(note(1, null), on)).toBe('undated')
    expect(reminderDue(note(1, '2026-12-01', true), on)).toBe('done')
    expect(
      dueReminderCount([note(1, '2026-12-15'), note(2, '2026-12-16'), note(3, '2026-12-17'), note(4, '2026-12-01', true)], on),
    ).toBe(2)
  })

  it('orders as the server does: open first, earliest due, undated last, newest first on a tie', () => {
    const rows = [note(1, '2026-12-20'), note(2, null), note(3, '2026-12-10', true), note(4, '2026-12-18'), note(5, '2026-12-18')]
    expect(sortReminders(rows).map((r) => r.id)).toEqual([5, 4, 1, 2, 3])
  })
})

describe('dashboard cards', () => {
  it("shows today's stock IN / OUT and cash Receive / Pay", () => {
    const wrapper = mount(TodayTiles, { props: { today } })
    const stock = wrapper.get('[data-testid="tile-today-stock"]')
    expect(stock.get('[data-testid="tile-value"]').text()).toBe('3 entries')
    expect(stock.text()).toContain('100')
    expect(stock.text()).toContain('28.25')
    const cash = wrapper.get('[data-testid="tile-today-cash"]')
    expect(cash.get('[data-testid="tile-value"]').text()).toBe('2 entries')
    expect(cash.text()).toContain('Receive')
    expect(cash.text()).toContain('₹1,25,000.00')
    expect(cash.text()).toContain('Pay')
    expect(cash.text()).toContain('₹2,500.50')
  })

  it('lists the latest actions with their screen names, or says there are none', () => {
    const empty = mount(ActivityFeed, { props: { activity: { scope: 'own', rows: [] } } })
    expect(empty.text()).toContain('No activity yet.')
    expect(empty.text()).toContain('Your actions')
    expect(empty.text()).not.toContain('View all')

    const feed = mount(ActivityFeed, {
      props: {
        activity: {
          scope: 'all',
          rows: [
            {
              id: 9,
              module: 'STOCK',
              action: 'STOCK_IN',
              description: 'Stock in 10 g',
              actor: 'zz head',
              actor_type: 'user',
              created_at: '2026-12-16 13:22:00',
            },
            { id: 8, module: 'ADMIN', action: 'USER_CREATE', description: null, actor: 'admin', actor_type: 'admin', created_at: null },
          ],
        },
      },
    })
    expect(feed.findAll('li')).toHaveLength(2)
    expect(feed.text()).toContain('Stock In')
    expect(feed.text()).toContain('16-Dec-2026 01:22 PM')
    expect(feed.text()).toContain('User Created')
    expect(feed.text()).toContain('Everyone')
  })

  it('lists gold by item with its totals', () => {
    const wrapper = mount(ItemBalanceCard, {
      props: {
        items: [{ item_id: 9, item_name: 'GOLD', grams: 1000, purity: 1000 }],
        totals: { grams: 1000, purity: 1000 },
      },
    })
    expect(wrapper.text()).toContain('GOLD')
    expect(wrapper.get('tfoot').text()).toContain('1,000')

    const none = mount(ItemBalanceCard, { props: { items: [], totals: { grams: 0, purity: 0 } } })
    expect(none.text()).toContain('No items yet.')
    expect(none.find('[role="radiogroup"]').exists()).toBe(false)
  })

  it('draws gold by item as a pie, purity or grams, each item keeping its colour', async () => {
    const wrapper = mount(ItemBalanceCard, {
      props: {
        items: [
          { item_id: 2, item_name: 'SILVER', grams: 40, purity: 0 },
          { item_id: 9, item_name: 'GOLD', grams: 100, purity: 92 },
          { item_id: 11, item_name: 'FITEM', grams: -5, purity: -4.6 },
        ],
        totals: { grams: 135, purity: 87.4 },
      },
    })
    const swatch = (row: number) => (wrapper.findAll('[data-testid="item-row"]')[row].find('[aria-hidden="true"]').element as HTMLElement).style.background

    // Purity: only GOLD is above zero, so it is the whole pie.
    expect(wrapper.find('[data-testid="pie"] circle').exists()).toBe(true)
    expect(wrapper.text()).toContain('Share of purity')
    expect(wrapper.findAll('[data-testid="item-row"]')[1].text()).toContain('100%')
    expect(wrapper.get('[data-testid="pie-below-zero"]').text()).toContain('FITEM')
    const goldColour = swatch(1)
    expect(swatch(0)).toBe('') // SILVER: 0 purity, not drawn
    expect(swatch(2)).toBe('') // FITEM: below zero

    // Grams: SILVER and GOLD are slices; GOLD keeps its colour.
    await wrapper.findAll('[role="radio"]')[1].trigger('click')
    expect(wrapper.text()).toContain('Share of grams')
    expect(wrapper.findAll('[data-testid="pie-slice"]')).toHaveLength(2)
    expect(swatch(1)).toBe(goldColour)
    expect(swatch(0)).not.toBe('')
    expect(swatch(0)).not.toBe(goldColour)
    expect(wrapper.findAll('[data-testid="item-row"]')[0].text()).toContain('29%') // 40 of 140 g
  })
})

// The Reminders panel against a fake API: real notes, not dummy data.
const api = vi.hoisted(() => ({
  list: vi.fn(),
  create: vi.fn(),
  update: vi.fn(),
  remove: vi.fn(),
}))
vi.mock('@/lib/remindersApi', () => ({ remindersApi: api, createRemindersApi: () => api }))
vi.mock('@/lib/userDetailsApi', () => ({ userDetailsApi: { list: vi.fn().mockResolvedValue([]) } }))
vi.mock('@/stores/auth', () => ({ useAuthStore: () => ({ user: { user_id: 5 } }) }))

describe('the Reminders panel', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.clearAllMocks()
  })

  async function mountPanel(rows: Reminder[]) {
    api.list.mockResolvedValue(rows)
    const { default: RemindersPanel } = await import('@/components/dashboard/RemindersPanel.vue')
    const wrapper = mount(RemindersPanel, { props: { today: '2026-12-16' }, global: { plugins: [createPinia()] } })
    await flushPromises()
    return wrapper
  }

  it('loads the notes, open ones first, with the due count, completed ones hidden', async () => {
    const wrapper = await mountPanel([
      note(1, '2026-12-20'),
      note(2, '2026-12-14', false, { added_by: 7, added_by_name: 'zz head' }),
      note(3, '2026-12-16'),
      note(4, '2026-12-01', true),
    ])
    expect(api.list).toHaveBeenCalledOnce()
    const rows = wrapper.findAll('[data-testid="reminder-row"]')
    expect(rows.map((r) => r.text().slice(0, 6))).toEqual(['note 2', 'note 3', 'note 1'])
    expect(rows[0].text()).toContain('Overdue')
    expect(rows[0].text()).toContain('From zz head')
    expect(rows[1].text()).toContain('Due today')
    expect(wrapper.get('[data-testid="reminders-due-count"]').text()).toBe('2')
    expect(wrapper.text()).toContain('Show completed (1)')
  })

  it('marks a note done through the API', async () => {
    const wrapper = await mountPanel([note(3, '2026-12-16')])
    api.update.mockResolvedValue(note(3, '2026-12-16', true))
    await wrapper.get('[aria-label="Mark reminder done"]').trigger('click')
    await flushPromises()
    expect(api.update).toHaveBeenCalledWith(3, { is_completed: true })
    expect(wrapper.findAll('[data-testid="reminder-row"]')).toHaveLength(0)
    expect(wrapper.text()).toContain('Every reminder is done.')
  })

  it('adds a note for the user by default, due today', async () => {
    const wrapper = await mountPanel([])
    expect(wrapper.get('[data-testid="reminders-empty"]').text()).toContain('No reminders yet')
    api.create.mockResolvedValue(note(10, '2026-12-16'))
    await wrapper.findAll('button').find((b) => b.text() === 'New')!.trigger('click')
    await wrapper.get('#reminder_description').setValue('  Call the refiner  ')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(api.create).toHaveBeenCalledWith({ description: 'Call the refiner', remainder_at: '2026-12-16', assign_to: 5 })
    expect(wrapper.findAll('[data-testid="reminder-row"]')).toHaveLength(1)
  })

  it('refuses an empty note without calling the API', async () => {
    const wrapper = await mountPanel([])
    await wrapper.findAll('button').find((b) => b.text() === 'New')!.trigger('click')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(api.create).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Enter what to remember.')
  })
})
