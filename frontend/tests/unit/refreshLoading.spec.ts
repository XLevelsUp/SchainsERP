import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { RefreshCw } from 'lucide-vue-next'
import BaseButton from '@/components/ui/BaseButton.vue'
import LoadingOverlay from '@/components/ui/LoadingOverlay.vue'

// Refresh shows a loader (2026-12-08): the button spins its icon and can't be
// clicked again, and the results underneath are covered by "Refreshing…".

describe('BaseButton loading', () => {
  it('disables the button and spins its icon while loading', () => {
    const button = mount(BaseButton, { props: { icon: RefreshCw, loading: true }, slots: { default: 'Refresh' } })
    expect(button.find('button').attributes('disabled')).toBeDefined()
    expect(button.find('button').attributes('aria-busy')).toBe('true')
    expect(button.find('svg').classes()).toContain('animate-spin')
    expect(button.text()).toBe('Refresh')
  })

  it('is the plain button when not loading', () => {
    const button = mount(BaseButton, { props: { icon: RefreshCw }, slots: { default: 'Refresh' } })
    expect(button.find('button').attributes('disabled')).toBeUndefined()
    expect(button.find('button').attributes('aria-busy')).toBeUndefined()
    expect(button.find('svg').classes()).not.toContain('animate-spin')
  })

  it('shows a spinner on a button without an icon', () => {
    const button = mount(BaseButton, { props: { loading: true }, slots: { default: 'Save' } })
    expect(button.findAll('svg')).toHaveLength(1)
    expect(button.find('svg').classes()).toContain('animate-spin')
  })

  it('stays disabled when disabled, whatever loading says', () => {
    const button = mount(BaseButton, { props: { disabled: true, loading: false } })
    expect(button.find('button').attributes('disabled')).toBeDefined()
  })
})

describe('LoadingOverlay', () => {
  it('keeps the content and covers it with "Refreshing…" while loading', () => {
    const overlay = mount(LoadingOverlay, { props: { loading: true }, slots: { default: '<table>rows</table>' } })
    expect(overlay.find('table').exists()).toBe(true)
    expect(overlay.find('[data-testid="loading-overlay"]').exists()).toBe(true)
    expect(overlay.find('[role="status"]').text()).toBe('Refreshing…')
    expect(overlay.attributes('aria-busy')).toBe('true')
  })

  it('is only the content when not loading', () => {
    const overlay = mount(LoadingOverlay, { slots: { default: '<table>rows</table>' } })
    expect(overlay.find('table').exists()).toBe(true)
    expect(overlay.find('[data-testid="loading-overlay"]').exists()).toBe(false)
    expect(overlay.attributes('aria-busy')).toBeUndefined()
  })
})
