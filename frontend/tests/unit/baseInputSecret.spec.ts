import { afterEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

// The special password (2026-12-05): masked, but not a password field, so the
// browser doesn't offer to save it as the login password.

async function mountInput(props: Record<string, unknown>) {
  vi.resetModules()
  const { default: BaseInput } = await import('@/components/ui/BaseInput.vue')
  return mount(BaseInput, { props: { id: 'x', label: 'Special password', ...props } })
}

afterEach(() => vi.unstubAllGlobals())

describe('BaseInput secret', () => {
  it('is a masked text field where the browser can mask text, ignored by password managers', async () => {
    vi.stubGlobal('CSS', { supports: (prop: string) => prop === '-webkit-text-security' })
    const input = (await mountInput({ secret: true })).find('input')
    expect(input.attributes('type')).toBe('text')
    expect(input.attributes('autocomplete')).toBe('off')
    expect(input.classes()).toContain('secret-input')
    expect(input.attributes('data-lpignore')).toBe('true')
    expect(input.attributes('data-1p-ignore')).toBe('true')
    expect(input.attributes('spellcheck')).toBe('false')
  })

  it('falls back to a password field where text can\'t be masked', async () => {
    vi.stubGlobal('CSS', { supports: () => false })
    const input = (await mountInput({ secret: true })).find('input')
    expect(input.attributes('type')).toBe('password')
    expect(input.attributes('autocomplete')).toBe('new-password')
  })

  it('blocks copying a secret out, but not other fields', async () => {
    vi.stubGlobal('CSS', { supports: () => true })
    const secret = new Event('copy', { cancelable: true })
    ;(await mountInput({ secret: true })).find('input').element.dispatchEvent(secret)
    expect(secret.defaultPrevented).toBe(true)
    const plain = new Event('copy', { cancelable: true })
    ;(await mountInput({ type: 'password' })).find('input').element.dispatchEvent(plain)
    expect(plain.defaultPrevented).toBe(false)
  })

  it('leaves a normal password field alone', async () => {
    const input = (await mountInput({ type: 'password', autocomplete: 'current-password' })).find('input')
    expect(input.attributes('type')).toBe('password')
    expect(input.attributes('autocomplete')).toBe('current-password')
    expect(input.attributes('data-lpignore')).toBeUndefined()
  })

  // The eye and the copy button (2026-12-10).
  it('has an eye that shows and hides what was typed', async () => {
    vi.stubGlobal('CSS', { supports: () => true })
    const wrapper = await mountInput({ secret: true, modelValue: 'typed-secret' })
    const eye = wrapper.find('[data-testid="secret-reveal"]')
    expect(eye.attributes('aria-label')).toBe('Show password')
    await eye.trigger('click')
    expect(wrapper.find('input').classes()).not.toContain('secret-input')
    expect(wrapper.find('input').attributes('type')).toBe('text')
    expect(eye.attributes('aria-label')).toBe('Hide password')
    // Shown, it can be copied out like any text.
    const copy = new Event('copy', { cancelable: true })
    wrapper.find('input').element.dispatchEvent(copy)
    expect(copy.defaultPrevented).toBe(false)
    await eye.trigger('click')
    expect(wrapper.find('input').classes()).toContain('secret-input')
  })

  it("shows a password field as text where text can't be masked", async () => {
    vi.stubGlobal('CSS', { supports: () => false })
    const wrapper = await mountInput({ secret: true, modelValue: 'typed-secret' })
    await wrapper.find('[data-testid="secret-reveal"]').trigger('click')
    expect(wrapper.find('input').attributes('type')).toBe('text')
  })

  it('copies the typed secret to the clipboard, and is off while empty', async () => {
    vi.stubGlobal('CSS', { supports: () => true })
    const writeText = vi.fn().mockResolvedValue(undefined)
    vi.stubGlobal('navigator', { clipboard: { writeText } })
    expect((await mountInput({ secret: true })).find('[data-testid="secret-copy"]').attributes('disabled')).toBeDefined()
    const wrapper = await mountInput({ secret: true, modelValue: 'typed-secret' })
    const button = wrapper.find('[data-testid="secret-copy"]')
    await button.trigger('click')
    await flushPromises()
    expect(writeText).toHaveBeenCalledWith('typed-secret')
    expect(button.attributes('aria-label')).toBe('Copied')
  })

  it('gives other fields neither button', async () => {
    const wrapper = await mountInput({ type: 'password' })
    expect(wrapper.find('[data-testid="secret-reveal"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="secret-copy"]').exists()).toBe(false)
  })
})
