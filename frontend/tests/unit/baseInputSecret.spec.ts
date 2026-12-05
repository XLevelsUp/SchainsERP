import { afterEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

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
})
