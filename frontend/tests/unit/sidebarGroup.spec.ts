import { mount, RouterLinkStub } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import AppSidebar from '@/components/layout/AppSidebar.vue'
import type { NavItem } from '@/types/nav'

vi.mock('vue-router', async (original) => ({ ...(await original<object>()), useRoute: () => ({ path: '/' }) }))

const icon = { template: '<i />' }
const items = (label: string): NavItem[] => [
  { type: 'group', label, icon, children: [{ type: 'link', label: 'Customers', to: '/company/customers', icon }] },
]

describe('sidebar group', () => {
  it("stays open when the company's name arrives after it was opened", async () => {
    const wrapper = mount(AppSidebar, {
      props: { items: items('Company'), title: 'SchainsERP' },
      global: { stubs: { RouterLink: RouterLinkStub } },
    })
    const group = () => wrapper.findAll('nav button').find((b) => /Company|NIHAA/.test(b.text()))!
    await group().trigger('click')
    expect(group().attributes('aria-expanded')).toBe('true')

    await wrapper.setProps({ items: items('NIHAA JEWELS') })
    expect(group().text()).toContain('NIHAA JEWELS')
    expect(group().attributes('aria-expanded')).toBe('true')
  })
})
