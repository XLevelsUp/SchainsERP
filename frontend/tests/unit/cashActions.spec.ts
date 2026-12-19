import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRolesApi } from '@/lib/rolesApi'
import { adminApi } from '@/admin/lib/adminApi'
import {
  allowedCashActions,
  CASH_ACTIONS,
  cashActionsSummary,
  roleCashActions,
  sameCashActions,
  sortCashActions,
} from '@/lib/cashActions'
import RolesView from '@/admin/views/RolesView.vue'
import { rolesApi } from '@/admin/lib/resources'
import type { Role } from '@/types'

// Cash Management's buttons per role (agreed 2026-12-19): set on the
// console's Roles View (no special password), shown on Cash Management only
// for the picked user's role.

vi.mock('@/admin/lib/resources', () => ({
  rolesApi: { list: vi.fn(), setCashActions: vi.fn(), create: vi.fn() },
}))

const ROLES: Role[] = [
  { id: 3, role: 'HEAD', touch: null, is_active: true, cash_actions: null, allowed_cash_actions: [...CASH_ACTIONS] },
  { id: 5, role: 'SALARY', touch: null, is_active: true, cash_actions: null, allowed_cash_actions: ['PAY', 'RECEIVE'] },
]

describe('cash action helpers', () => {
  it('gives every button to a row without the field, and only the listed ones otherwise', () => {
    expect([...allowedCashActions(null)]).toEqual([...CASH_ACTIONS])
    expect([...allowedCashActions({})]).toEqual([...CASH_ACTIONS])
    expect([...allowedCashActions({ cash_actions: ['RECEIVE', 'PAY', 'FLY'] })]).toEqual(['RECEIVE', 'PAY'])
    expect([...allowedCashActions({ cash_actions: [] })]).toEqual([])
  })

  it("reads a role's buttons in button order, starting values when never set", () => {
    expect(roleCashActions({ cash_actions: null, allowed_cash_actions: ['RECEIVE', 'PAY'] })).toEqual(['PAY', 'RECEIVE'])
    expect(roleCashActions({ cash_actions: ['AUTO_ENTRY', 'PAY'] })).toEqual(['PAY', 'AUTO_ENTRY'])
    expect(roleCashActions({})).toEqual([...CASH_ACTIONS])
    expect(sortCashActions(['SALE_GOLD', 'PAY', 'PAY', 'X'])).toEqual(['PAY', 'SALE_GOLD'])
  })

  it('summarises and compares lists', () => {
    expect(cashActionsSummary([])).toBe('None')
    expect(cashActionsSummary([...CASH_ACTIONS])).toBe('All seven')
    expect(cashActionsSummary(['RECEIVE', 'PAY'])).toBe('PAY, RECEIVE')
    expect(cashActionsSummary(['SALE_GOLD', 'GOLD_TO_CASH'])).toBe('Gold To Cash, Sale Gold')
    expect(sameCashActions(['RECEIVE', 'PAY'], ['PAY', 'RECEIVE'])).toBe(true)
    expect(sameCashActions(['PAY'], ['PAY', 'RECEIVE'])).toBe(false)
  })
})

describe('setCashActions', () => {
  afterEach(() => {
    vi.unstubAllGlobals()

  })

  it('PUTs the list to the role, without the special password', async () => {
    const saved = { ...ROLES[1], cash_actions: ['PAY', 'RECEIVE', 'SALE_GOLD'] }
    const fetchMock = vi
      .fn()
      .mockResolvedValue(new Response(JSON.stringify({ success: true, message: 'ok', data: saved }), { status: 200 }))
    vi.stubGlobal('fetch', fetchMock)

    const result = await createRolesApi(adminApi).setCashActions(5, ['PAY', 'RECEIVE', 'SALE_GOLD'])

    expect(result).toEqual(saved)
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit]
    expect(url).toMatch(/\/admin\/roles\/5\/cash-actions$/)
    expect(init.method).toBe('PUT')
    expect(JSON.parse(init.body as string)).toEqual({ cash_actions: ['PAY', 'RECEIVE', 'SALE_GOLD'] })
    expect((init.headers as Record<string, string>)['X-Special-Password']).toBeUndefined()
  })
})

describe('Roles View: Cash Management buttons', () => {
  const mounted: VueWrapper[] = []

  beforeEach(() => {
    setActivePinia(createPinia())
    vi.mocked(rolesApi.list).mockResolvedValue(ROLES.map((r) => ({ ...r })))
  })

  afterEach(() => {
    mounted.splice(0).forEach((w) => w.unmount())
    vi.clearAllMocks()
  })

  async function openView(role: string) {
    const wrapper = mount(RolesView, { global: { plugins: [createPinia()], stubs: { teleport: true } } })
    mounted.push(wrapper)
    await flushPromises()
    await wrapper.find(`[aria-label="View ${role}"]`).trigger('click')
    return wrapper
  }

  const ticked = (wrapper: VueWrapper) =>
    CASH_ACTIONS.filter((a) => (wrapper.find(`#cash_action_${a}`).element as HTMLInputElement).checked)
  const saveButton = (wrapper: VueWrapper) => wrapper.findAll('button').find((b) => b.text() === 'Save')!

  it('ticks the starting values in two groups, and saves a change', async () => {
    const wrapper = await openView('SALARY')
    const section = wrapper.find('[data-testid="role-cash-actions"]')

    expect(section.text()).toContain('Cash Management buttons')
    expect(section.text()).toContain('Never changed: these are the starting values.')
    expect(section.findAll('legend').map((l) => l.text())).toEqual(['Pay', 'Receive'])
    expect(section.findAll('label').map((l) => l.text())).toEqual([
      'PAY', 'Purchase Gold', 'Gold To Cash', 'RECEIVE', 'Cash To Gold', 'Sale Gold', 'Auto Entry',
    ])
    expect(ticked(wrapper)).toEqual(['PAY', 'RECEIVE'])
    expect(saveButton(wrapper).attributes('disabled')).toBeDefined()

    vi.mocked(rolesApi.setCashActions).mockResolvedValue({
      ...ROLES[1],
      cash_actions: ['PAY', 'RECEIVE', 'SALE_GOLD'],
      allowed_cash_actions: ['PAY', 'RECEIVE', 'SALE_GOLD'],
    })
    await wrapper.find('#cash_action_SALE_GOLD').setValue(true)
    expect(saveButton(wrapper).attributes('disabled')).toBeUndefined()
    await saveButton(wrapper).trigger('click')
    await flushPromises()

    expect(rolesApi.setCashActions).toHaveBeenCalledWith(5, ['PAY', 'RECEIVE', 'SALE_GOLD'])
    expect(ticked(wrapper)).toEqual(['PAY', 'RECEIVE', 'SALE_GOLD'])
    expect(saveButton(wrapper).attributes('disabled')).toBeDefined()
    expect(wrapper.find('[data-testid="role-cash-actions"]').text()).not.toContain('Never changed')
  })

  it('can switch every button off, and shows a refusal from the server', async () => {
    const wrapper = await openView('HEAD')
    expect(ticked(wrapper)).toEqual([...CASH_ACTIONS])

    for (const action of CASH_ACTIONS) await wrapper.find(`#cash_action_${action}`).setValue(false)
    expect(ticked(wrapper)).toEqual([])

    const { ApiError } = await import('@/lib/api')
    vi.mocked(rolesApi.setCashActions).mockRejectedValue(
      new ApiError('Bad', 422, { 'cash_actions.0': ['Unknown Cash Management action.'] }),
    )
    await saveButton(wrapper).trigger('click')
    await flushPromises()

    expect(rolesApi.setCashActions).toHaveBeenCalledWith(3, [])
    expect(wrapper.find('[role="alert"]').text()).toBe('Unknown Cash Management action.')
  })
})
