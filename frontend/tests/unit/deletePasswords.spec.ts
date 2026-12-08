import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { ApiError } from '@/lib/api'
import { deleteBody, deletePasswordError, useConfirmedDelete } from '@/lib/confirmDelete'
import { createBankDetailsApi } from '@/lib/bankDetailsApi'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import { wholeRupees, wholeRupeesInput } from '@/admin/lib/userForm'
import { rupees } from '@/lib/closingStock'

const wrong = new ApiError('The password is incorrect.', 422, { current_password: ['The password is incorrect.'] })

describe('deleting asks for a password', () => {
  it('sends the login password in the DELETE body, nothing in the console', async () => {
    const client = { delete: vi.fn().mockResolvedValue({}) }
    await createBankDetailsApi(client as never).remove(7, ' pass ')
    expect(client.delete).toHaveBeenCalledWith(expect.stringContaining('/7'), { current_password: ' pass ' })
    expect(deleteBody(undefined)).toBeUndefined()
  })

  it('keeps the prompt open for a wrong password and the lock only', () => {
    expect(deletePasswordError(wrong)).toBe('The password is incorrect.')
    expect(deletePasswordError(new ApiError('bad', 422, { special_password: ['Nope.'] }))).toBe('Nope.')
    expect(deletePasswordError(new ApiError('Locked.', 429))).toBe('Locked.')
    expect(deletePasswordError(new ApiError('In use.', 422))).toBeNull()
  })

  it('closes after a delete or another failure, not after a wrong password', async () => {
    const onError = vi.fn()
    const run = vi.fn().mockRejectedValueOnce(wrong).mockRejectedValueOnce(new ApiError('In use.', 422)).mockResolvedValue(undefined)
    const deletion = useConfirmedDelete<{ id: number }>({ run, onError })

    deletion.ask({ id: 1 })
    await deletion.confirm('a')
    expect(deletion.target).toEqual({ id: 1 })
    expect(deletion.error).toBe('The password is incorrect.')

    await deletion.confirm('b')
    expect(deletion.target).toBeNull()
    expect(onError).toHaveBeenCalledOnce()

    deletion.ask({ id: 2 })
    await deletion.confirm('c')
    expect(deletion.target).toBeNull()
    expect(run).toHaveBeenLastCalledWith({ id: 2 }, 'c')
  })
})

describe('the dropdown X shows everything', () => {
  const clear = async (props: Record<string, unknown>) => {
    const wrapper = mount(BaseSelect, { props, global: { plugins: [createPinia()] } })
    const x = wrapper.find('[aria-label="Clear selection"]')
    if (!x.exists()) return 'hidden'
    await x.trigger('click')
    return wrapper.emitted('update:modelValue')?.[0]?.[0]
  }
  const status = [{ value: 'active', label: 'Active' }, { value: 'all', label: 'All' }]

  it('goes to the list\'s own "all" choice', async () => {
    expect(await clear({ modelValue: 'active', options: status })).toBe('all')
    expect(await clear({ modelValue: '3', options: [{ value: '', label: 'All roles' }, { value: '3', label: 'HEAD' }] })).toBe('')
  })

  it('empties a list without one, and is hidden when there is nothing to reset', async () => {
    expect(await clear({ modelValue: 3, options: [{ value: 3, label: 'GOLD' }] })).toBeNull()
    expect(await clear({ modelValue: 'all', options: status })).toBe('hidden')
    expect(await clear({ modelValue: 'asc', clearTo: 'desc', options: [{ value: 'asc', label: 'Oldest' }] })).toBe('desc')
  })
})

describe('salary is in whole rupees', () => {
  const type = (keys: string) => wholeRupees([...keys].reduce((box, key) => wholeRupeesInput(box + key), ''))

  it('drops what follows a decimal point instead of joining it on', () => {
    expect(type('12.50')).toBe('12')
    expect(type('650')).toBe('650')
    expect(wholeRupees(wholeRupeesInput('1,250.75'))).toBe('1250')
    expect(type('.5')).toBe('5')
    expect(type('-40')).toBe('40')
  })

  it('shows Closing Stock salary without decimals', () => {
    expect(rupees('7531.00')).toBe('7531')
    expect(rupees('7530.60')).toBe('7531')
    expect(rupees(null)).toBe('0')
  })
})
