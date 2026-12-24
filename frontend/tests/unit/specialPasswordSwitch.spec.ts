import { afterEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import SpecialPasswordDialog from '@/admin/components/SpecialPasswordDialog.vue'
import { LOGIN_PASSWORD_PROMPT } from '@/lib/confirmDelete'
import {
  SPECIAL_PASSWORD_REQUIRED_HEADER,
  noteSpecialPasswordSwitch,
  specialPasswordRequired,
} from '@/lib/specialPasswordSwitch'

// The special password switch (2026-12-23, for development): the backend's
// SPECIAL_PASSWORD_ENABLED, read off every API response.

function headers(value: string | null) {
  return { get: (name: string) => (name === SPECIAL_PASSWORD_REQUIRED_HEADER ? value : null) }
}

const props = { title: 'Delete', message: 'Sure?' }

afterEach(() => {
  specialPasswordRequired.value = true
  document.body.innerHTML = ''
})

describe('special password switch', () => {
  it('starts on, and follows the server header', () => {
    expect(specialPasswordRequired.value).toBe(true)
    noteSpecialPasswordSwitch(headers('0'))
    expect(specialPasswordRequired.value).toBe(false)
    noteSpecialPasswordSwitch(headers(null))
    expect(specialPasswordRequired.value).toBe(false)
    noteSpecialPasswordSwitch(headers('1'))
    expect(specialPasswordRequired.value).toBe(true)
  })

  it('switched on, the dialog asks and confirms nothing by itself', () => {
    const wrapper = mount(SpecialPasswordDialog, { props, attachTo: document.body })
    expect(wrapper.emitted('confirm')).toBeUndefined()
    expect(document.body.textContent).toContain('Special password')
  })

  it('switched off, the dialog confirms at once without showing', () => {
    specialPasswordRequired.value = false
    const wrapper = mount(SpecialPasswordDialog, { props, attachTo: document.body })
    expect(wrapper.emitted('confirm')).toEqual([['']])
    expect(document.body.textContent).not.toContain('Special password')
  })

  // A company page reloaded in the browser: the prompt opens before the first
  // API response says the password is off.
  it('confirms once when it learns it is off after opening', async () => {
    const wrapper = mount(SpecialPasswordDialog, { props, attachTo: document.body })
    noteSpecialPasswordSwitch(headers('0'))
    await nextTick()
    expect(wrapper.emitted('confirm')).toEqual([['']])
    expect(document.body.textContent).not.toContain('Special password')
    noteSpecialPasswordSwitch(headers('1'))
    await nextTick()
    noteSpecialPasswordSwitch(headers('0'))
    await nextTick()
    expect(wrapper.emitted('confirm')).toHaveLength(1)
  })

  it('does not confirm again while a typed password is being checked', async () => {
    const wrapper = mount(SpecialPasswordDialog, { props: { ...props, submitting: true }, attachTo: document.body })
    noteSpecialPasswordSwitch(headers('0'))
    await nextTick()
    expect(wrapper.emitted('confirm')).toBeUndefined()
  })

  it('switched off, it still shows when the server refuses', () => {
    specialPasswordRequired.value = false
    mount(SpecialPasswordDialog, { props: { ...props, error: 'The special password is incorrect.' }, attachTo: document.body })
    expect(document.body.textContent).toContain('The special password is incorrect.')
  })

  it('switched off, the login password prompt still asks', () => {
    specialPasswordRequired.value = false
    const wrapper = mount(SpecialPasswordDialog, { props: { ...props, ...LOGIN_PASSWORD_PROMPT }, attachTo: document.body })
    expect(wrapper.emitted('confirm')).toBeUndefined()
    expect(document.body.textContent).toContain('Your login password')
  })
})
